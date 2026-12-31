<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Tests\Unit\Helper;

use Ayacoo\AyacooSoundcloud\Helper\SoundcloudHelper;
use Ayacoo\AyacooSoundcloud\Service\EmbeddingRestrictionRegistry;
use GuzzleHttp\Exception\ConnectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\AbstractOEmbedHelper;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SoundcloudHelperTest extends UnitTestCase
{
    private const SOUNDCLOUD_URL = 'https://soundcloud.com/';

    protected bool $resetSingletonInstances = true;

    private SoundcloudHelper $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new SoundcloudHelper('soundcloud');
    }

    #[Test]
    public function isAbstractOEmbedHelper(): void
    {
        self::assertInstanceOf(AbstractOEmbedHelper::class, $this->subject);
    }

    #[Test]
    #[DataProvider('handleSoundcloudTitleDataProvider')]
    public function handleSoundcloudTitleReturnsFilteredTitle(string $input, string $expected)
    {
        $params = [$input];
        $methodName = 'handleSoundcloudTitle';
        $result = $this->buildReflectionForProtectedFunction($methodName, $params);

        self::assertEquals($expected, $result);
    }

    public static function handleSoundcloudTitleDataProvider(): array
    {
        $maxLengthText = self::generateRandomString(300);
        return [
            'No filter needed' => [
                'Test',
                'Test',
            ],
            'Strip Tags' => [
                '<h1>Test</h1>',
                'Test',
            ],
            'Trim' => [
                'Test     ',
                'Test',
            ],
            'MaxLength' => [
                $maxLengthText,
                substr($maxLengthText, 0, 255),
            ],
        ];
    }

    #[Test]
    public function getOEmbedUrlWithJsonFormat(): void
    {
        $mediaId = 'user/song';
        $expectedUrl = self::SOUNDCLOUD_URL . 'oembed?format=json&url=' . self::SOUNDCLOUD_URL . $mediaId;

        $params = [$mediaId];
        $methodName = 'getOEmbedUrl';
        $actualUrl = $this->buildReflectionForProtectedFunction($methodName, $params);

        self::assertEquals($expectedUrl, $actualUrl);
    }

    #[Test]
    public function getOEmbedUrlWithXmlFormat(): void
    {
        $mediaId = 'user/another-song';
        $format = 'xml';
        $expectedUrl = self::SOUNDCLOUD_URL . 'oembed?format=' . $format . '&url=' . self::SOUNDCLOUD_URL . $mediaId;

        $params = [$mediaId, $format];
        $methodName = 'getOEmbedUrl';
        $actualUrl = $this->buildReflectionForProtectedFunction($methodName, $params);

        self::assertEquals($expectedUrl, $actualUrl);
    }

    #[Test]
    #[DataProvider('getAudioIdDataProvider')]
    public function getAudioIdWithValidUrlReturnsAudioIdOrNull(string $url, mixed $expectedAudioId)
    {
        $params = [$url];
        $methodName = 'getAudioId';
        $actualAudioId = $this->buildReflectionForProtectedFunction($methodName, $params);

        self::assertSame($expectedAudioId, $actualAudioId);
    }

    public static function getAudioIdDataProvider(): array
    {
        return [
            ['https://www.soundcloud.com/username/songname', 'username/songname'],
            ['https://www.soundcloud.com/username/songname?playlist', 'username/songname'],
            ['https://soundcloud.com/user_name/song_name', 'user_name/song_name'],
            ['https://soundcloud.com/user-name/track123', 'user-name/track123'],
            ['https://soundcloud.com/', null],
            ['https://google.com', null],
        ];
    }

    #[Test]
    public function getOEmbedDataWithEmbedDataReturnsOptimizedArray()
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/soundcloud');

        /** @var SoundcloudHelper|\PHPUnit\Framework\MockObject\MockObject $soundcloudHelperMock */
        $soundcloudHelperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOEmbedData', 'getOnlineMediaId'])
            ->getMock();

        $title = 'Alan Walker, Dash Berlin, Vikkstar - Better Off (Alone, Pt. III) by Alan Walker';
        $author = 'Dash Berlin';
        $oEmbedData = [
            'width' => 100,
            'height' => '100%',
            'title' => $title,
            'author_name' => $author,
        ];

        $soundcloudHelperMock->expects(self::any())
            ->method('getOnlineMediaId')
            ->with($fileResourceMock)
            ->willReturn('alanwalker/better-off-alone-pt-iii-1');
        $soundcloudHelperMock->expects(self::any())->method('getOEmbedData')->willReturn($oEmbedData);

        $expected = [
            'width' => 100,
            'height' => 225,
            'title' => $title,
            'author' => $author,
            'soundcloud_html' => '',
            'soundcloud_thumbnail_url' => '',
            'soundcloud_author_url' => '',
        ];

        $result = $soundcloudHelperMock->getMetaData($fileResourceMock);

        self::assertSame($expected, $result);
    }

    #[Test]
    public function getOEmbedDataWithoutEmbedDataReturnsEmptyArray()
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/soundcloud');

        /** @var SoundcloudHelper|\PHPUnit\Framework\MockObject\MockObject $soundcloudHelperMock */
        $soundcloudHelperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOEmbedData', 'getOnlineMediaId'])
            ->getMock();

        $soundcloudHelperMock->expects(self::any())
            ->method('getOnlineMediaId')
            ->with($fileResourceMock)
            ->willReturn('alanwalker/better-off-alone-pt-iii-1');
        $soundcloudHelperMock->expects(self::any())->method('getOEmbedData')->willReturn(null);

        $result = $soundcloudHelperMock->getMetaData($fileResourceMock);
        self::assertSame([], $result);
    }

    #[Test]
    #[DataProvider('getOEmbedDataDataProvider')]
    public function getOEmbedDataDetectsEmbeddingRestriction(
        int $statusCode,
        string $body,
        ?array $expectedData,
        bool $expectedRestriction
    ): void {
        $requestFactoryMock = $this->createMock(RequestFactory::class);
        $requestFactoryMock->expects(self::once())
            ->method('request')
            ->willReturn(new Response((new StreamFactory())->createStream($body), $statusCode));
        GeneralUtility::addInstance(RequestFactory::class, $requestFactoryMock);

        self::assertSame($expectedData, $this->buildReflectionForProtectedFunction('getOEmbedData', ['user/song']));
        self::assertSame(
            $expectedRestriction,
            GeneralUtility::makeInstance(EmbeddingRestrictionRegistry::class)->isRestricted()
        );
    }

    public static function getOEmbedDataDataProvider(): array
    {
        return [
            'Embeddable track' => [200, '{"title":"Song"}', ['title' => 'Song'], false],
            'Invalid JSON' => [200, '<html></html>', null, false],
            'Embedding not allowed' => [403, '', null, true],
            'Unknown track' => [404, '', null, false],
            'SoundCloud error' => [503, '', null, false],
        ];
    }

    #[Test]
    public function getOEmbedDataReturnsNullIfSoundcloudIsNotReachable(): void
    {
        $requestFactoryMock = $this->createMock(RequestFactory::class);
        $requestFactoryMock->method('request')->willThrowException(
            new ConnectException('Connection failed', new Request('https://soundcloud.com/oembed'))
        );
        GeneralUtility::addInstance(RequestFactory::class, $requestFactoryMock);

        self::assertNull($this->buildReflectionForProtectedFunction('getOEmbedData', ['user/song']));
        self::assertFalse(GeneralUtility::makeInstance(EmbeddingRestrictionRegistry::class)->isRestricted());
    }

    #[Test]
    public function transformUrlToFileWithoutOEmbedDataCreatesNoFile(): void
    {
        $soundcloudHelperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOEmbedData', 'findExistingFileByOnlineMediaId', 'createNewFile'])
            ->getMock();
        $soundcloudHelperMock->method('findExistingFileByOnlineMediaId')->willReturn(null);
        $soundcloudHelperMock->method('getOEmbedData')->willReturn(null);
        $soundcloudHelperMock->expects(self::never())->method('createNewFile');

        $result = $soundcloudHelperMock->transformUrlToFile(
            'https://soundcloud.com/user/not-embeddable',
            $this->createMock(Folder::class)
        );

        self::assertNull($result);
    }

    #[Test]
    #[DataProvider('transformUrlToFileDataProvider')]
    public function transformUrlToFileWithOEmbedDataCreatesFile(array $oEmbedData, string $expectedFileName): void
    {
        $folderMock = $this->createMock(Folder::class);
        $fileMock = $this->createMock(File::class);

        $soundcloudHelperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOEmbedData', 'findExistingFileByOnlineMediaId', 'createNewFile'])
            ->getMock();
        $soundcloudHelperMock->method('findExistingFileByOnlineMediaId')->willReturn(null);
        $soundcloudHelperMock->method('getOEmbedData')->willReturn($oEmbedData);
        $soundcloudHelperMock->expects(self::once())
            ->method('createNewFile')
            ->with($folderMock, $expectedFileName, 'user/song')
            ->willReturn($fileMock);

        self::assertSame(
            $fileMock,
            $soundcloudHelperMock->transformUrlToFile('https://soundcloud.com/user/song', $folderMock)
        );
    }

    public static function transformUrlToFileDataProvider(): array
    {
        return [
            'Title is used as file name' => [['title' => 'Song by User'], 'Song by User.soundcloud'],
            'Media id is used without title' => [['title' => ''], 'user/song.soundcloud'],
        ];
    }

    #[Test]
    public function getPublicUrlReturnsPublicUrl()
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/soundcloud');

        /** @var SoundcloudHelper|\PHPUnit\Framework\MockObject\MockObject $soundcloudHelperMock */
        $soundcloudHelperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOnlineMediaId'])
            ->getMock();

        $soundcloudHelperMock->expects(self::any())
            ->method('getOnlineMediaId')
            ->with($fileResourceMock)
            ->willReturn('alanwalker/better-off-alone-pt-iii-1');

        $expected = 'https://soundcloud.com/alanwalker/better-off-alone-pt-iii-1';

        $result = $soundcloudHelperMock->getPublicUrl($fileResourceMock);
        self::assertSame($expected, $result);
    }

    #[Test]
    #[DataProvider('isAllowedPreviewImageUrlDataProvider')]
    public function isAllowedPreviewImageUrlOnlyAcceptsSoundcloudHosts(string $url, bool $expected): void
    {
        $result = $this->buildReflectionForProtectedFunction('isAllowedPreviewImageUrl', [$url]);

        self::assertSame($expected, $result);
    }

    public static function isAllowedPreviewImageUrlDataProvider(): array
    {
        return [
            'SoundCloud CDN' => ['https://i1.sndcdn.com/artworks-000067273316-smsiqx-t500x500.jpg', true],
            'SoundCloud placeholder' => ['https://soundcloud.com/images/fb_placeholder.png', true],
            'Empty' => ['', false],
            'Absolute local path' => ['/etc/passwd', false],
            'Relative local path' => ['../config/system/settings.php', false],
            'File scheme' => ['file:///etc/passwd', false],
            'PHP stream wrapper' => ['php://filter/resource=/etc/passwd', false],
            'Internal address' => ['http://169.254.169.254/latest/meta-data/', false],
            'Unencrypted' => ['http://i1.sndcdn.com/image.jpg', false],
            'Foreign host' => ['https://example.com/i1.sndcdn.com/image.jpg', false],
            'Lookalike host' => ['https://evilsndcdn.com/image.jpg', false],
            'Host as prefix' => ['https://sndcdn.com.example.com/image.jpg', false],
            'Host as user info' => ['https://i1.sndcdn.com@example.com/image.jpg', false],
            'Foreign port' => ['https://i1.sndcdn.com:8080/image.jpg', false],
            'Trailing newline' => ["https://i1.sndcdn.com/image.jpg\n", false],
        ];
    }

    #[Test]
    public function getPreviewImageDoesNotReadLocalFiles(): void
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->method('getProperties')->willReturn(['soundcloud_thumbnail_url' => __FILE__]);

        $soundcloudHelperMock = $this->getMockBuilder(SoundcloudHelper::class)
            ->setConstructorArgs(['soundcloud'])
            ->onlyMethods(['getOEmbedData', 'getOnlineMediaId', 'getTempFolderPath'])
            ->getMock();
        $soundcloudHelperMock->method('getOnlineMediaId')->willReturn('user/song');
        $soundcloudHelperMock->method('getOEmbedData')->willReturn(null);
        $soundcloudHelperMock->method('getTempFolderPath')->willReturn(sys_get_temp_dir() . '/');

        self::assertSame('', $soundcloudHelperMock->getPreviewImage($fileResourceMock));
    }

    private function buildReflectionForProtectedFunction(string $methodName, array $params)
    {
        $reflectionCalendar = new \ReflectionClass($this->subject);
        $method = $reflectionCalendar->getMethod($methodName);
        return $method->invokeArgs($this->subject, $params);
    }

    private static function generateRandomString(int $size): string
    {
        $bytes = random_bytes($size);
        $randomString = bin2hex($bytes);
        return substr($randomString, 0, $size);
    }
}
