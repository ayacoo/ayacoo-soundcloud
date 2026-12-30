<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Tests\Unit\Controller;

use Ayacoo\AyacooSoundcloud\Controller\OnlineMediaUpdateController;
use Ayacoo\AyacooSoundcloud\Helper\SoundcloudHelper;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\ProcessedFileRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class OnlineMediaUpdateControllerTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    protected function tearDown(): void
    {
        unset($GLOBALS['BE_USER']);
        parent::tearDown();
    }

    /**
     * @test
     * @dataProvider updateActionDeniesAccessDataProvider
     */
    public function updateActionDeniesAccess(string $extension, bool $canEditFile, bool $canEditTable): void
    {
        $this->prepareFileAndUser($extension, $canEditFile, $canEditTable);

        $registryMock = $this->createMock(OnlineMediaHelperRegistry::class);
        $registryMock->expects(self::never())->method('getOnlineMediaHelper');
        GeneralUtility::setSingletonInstance(OnlineMediaHelperRegistry::class, $registryMock);

        $metaDataRepositoryMock = $this->createMock(MetaDataRepository::class);
        $metaDataRepositoryMock->expects(self::never())->method('update');
        GeneralUtility::setSingletonInstance(MetaDataRepository::class, $metaDataRepositoryMock);

        $response = (new OnlineMediaUpdateController())->updateAction($this->buildRequest());

        self::assertSame(403, $response->getStatusCode());
    }

    public static function updateActionDeniesAccessDataProvider(): array
    {
        return [
            'File outside of writable file mounts' => ['soundcloud', false, true],
            'No permission to modify file metadata' => ['soundcloud', true, false],
            'Other online media type' => ['youtube', true, true],
        ];
    }

    /**
     * @test
     */
    public function updateActionUpdatesMetadataWithoutExposingServerPath(): void
    {
        $this->prepareFileAndUser('soundcloud', true, true);

        $helperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOnlineMediaId', 'getPreviewImage', 'getMetaData'])
            ->getMock();
        $helperMock->method('getOnlineMediaId')->willReturn('user/song');
        $helperMock->method('getPreviewImage')->willReturn('/var/www/html/public/typo3temp/image.jpg');
        $helperMock->method('getMetaData')->willReturn([
            'width' => 100,
            'height' => 225,
            'soundcloud_thumbnail_url' => 'https://i1.sndcdn.com/image.jpg',
        ]);
        $registryMock = $this->createMock(OnlineMediaHelperRegistry::class);
        $registryMock->method('getOnlineMediaHelper')->willReturn($helperMock);
        GeneralUtility::setSingletonInstance(OnlineMediaHelperRegistry::class, $registryMock);

        $metaDataRepositoryMock = $this->createMock(MetaDataRepository::class);
        $metaDataRepositoryMock->expects(self::once())->method('update')->with(42, [
            'width' => 100,
            'height' => 225,
            'soundcloud_thumbnail_url' => 'https://i1.sndcdn.com/image.jpg',
        ]);
        GeneralUtility::setSingletonInstance(MetaDataRepository::class, $metaDataRepositoryMock);

        $processedFileRepositoryMock = $this->createMock(ProcessedFileRepository::class);
        $processedFileRepositoryMock->method('findAllByOriginalFile')->willReturn([]);
        GeneralUtility::setSingletonInstance(ProcessedFileRepository::class, $processedFileRepositoryMock);

        $response = (new OnlineMediaUpdateController())->updateAction($this->buildRequest());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"success":true}', (string)$response->getBody());
    }

    private function prepareFileAndUser(string $extension, bool $canEditFile, bool $canEditTable): void
    {
        $fileMock = $this->createMock(File::class);
        $fileMock->method('getUid')->willReturn(42);
        $fileMock->method('getExtension')->willReturn($extension);
        $fileMock->method('checkActionPermission')->with('editMeta')->willReturn($canEditFile);

        $resourceFactoryMock = $this->createMock(ResourceFactory::class);
        $resourceFactoryMock->method('getFileObject')->with(42)->willReturn($fileMock);
        GeneralUtility::setSingletonInstance(ResourceFactory::class, $resourceFactoryMock);

        $backendUserMock = $this->createMock(BackendUserAuthentication::class);
        $backendUserMock->method('check')->with('tables_modify', 'sys_file_metadata')->willReturn($canEditTable);
        $GLOBALS['BE_USER'] = $backendUserMock;
    }

    private function buildRequest(): ServerRequest
    {
        return (new ServerRequest('https://example.com/', 'POST'))->withParsedBody(['uid' => '42']);
    }
}
