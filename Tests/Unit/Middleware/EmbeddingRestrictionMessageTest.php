<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Tests\Unit\Middleware;

use Ayacoo\AyacooSoundcloud\Middleware\EmbeddingRestrictionMessage;
use Ayacoo\AyacooSoundcloud\Service\EmbeddingRestrictionRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class EmbeddingRestrictionMessageTest extends UnitTestCase
{
    private const CORE_MESSAGE = 'online_media.error.invalid_url';
    private const OWN_MESSAGE = 'error.embedding_not_allowed';

    private FlashMessageService $flashMessageService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->flashMessageService = new FlashMessageService();
        $languageServiceMock = $this->createMock(LanguageService::class);
        $languageServiceMock->method('sL')->willReturnCallback(
            static fn (string $label): string => substr($label, (int)strrpos($label, ':') + 1)
        );
        $GLOBALS['LANG'] = $languageServiceMock;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['LANG']);
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('jsonResponseDataProvider')]
    public function processReplacesJsonErrorOnlyForRestrictedTracks(
        bool $restricted,
        string $routeIdentifier,
        array $responseData,
        array $expected
    ): void {
        $coreResponse = new JsonResponse($responseData, 200, ['X-Test' => '1']);
        $response = $this->process($restricted, $routeIdentifier, $coreResponse);

        self::assertSame($expected, json_decode((string)$response->getBody(), true));
        self::assertSame('1', $response->getHeaderLine('X-Test'));
    }

    public static function jsonResponseDataProvider(): array
    {
        $error = ['error' => self::CORE_MESSAGE];
        return [
            'Restricted track' => [true, 'ajax_online_media_create', $error, ['error' => self::OWN_MESSAGE]],
            'Other reason' => [false, 'ajax_online_media_create', $error, $error],
            'Other route' => [true, 'ajax_other', $error, $error],
            'File was created' => [true, 'ajax_online_media_create', ['file' => 1], ['file' => 1]],
        ];
    }

    #[Test]
    #[DataProvider('flashMessageDataProvider')]
    public function processReplacesFlashMessageOnlyForRestrictedTracks(bool $restricted, string $expected): void
    {
        $queue = $this->flashMessageService->getMessageQueueByIdentifier();
        $queue->addMessage(
            new FlashMessage('Other message'),
            new FlashMessage(self::CORE_MESSAGE, 'Title', ContextualFeedbackSeverity::ERROR)
        );

        $this->process($restricted, 'online_media', new JsonResponse());

        $messages = $queue->getAllMessages();
        self::assertCount(2, $messages);
        self::assertSame('Other message', $messages[0]->getMessage());
        self::assertSame($expected, $messages[1]->getMessage());
        self::assertSame('Title', $messages[1]->getTitle());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $messages[1]->getSeverity());
    }

    public static function flashMessageDataProvider(): array
    {
        return [
            'Restricted track' => [true, self::OWN_MESSAGE],
            'Other reason' => [false, self::CORE_MESSAGE],
        ];
    }

    private function process(bool $restricted, string $routeIdentifier, ResponseInterface $response): ResponseInterface
    {
        $registry = new EmbeddingRestrictionRegistry();
        if ($restricted) {
            $registry->markAsRestricted();
        }
        $handlerMock = $this->createMock(RequestHandlerInterface::class);
        $handlerMock->method('handle')->willReturn($response);
        $request = (new ServerRequest('https://example.com/typo3/'))
            ->withAttribute('route', new Route('/test', ['_identifier' => $routeIdentifier]));

        return (new EmbeddingRestrictionMessage($registry, $this->flashMessageService, new StreamFactory()))
            ->process($request, $handlerMock);
    }
}
