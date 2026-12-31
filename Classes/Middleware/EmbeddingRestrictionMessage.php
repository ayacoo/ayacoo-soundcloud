<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Middleware;

use Ayacoo\AyacooSoundcloud\Service\EmbeddingRestrictionRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessageService;

/**
 * TYPO3 reports every rejected online media URL as "Unknown/not allowed URL" and offers no event to change that.
 * If SoundCloud does not allow the track to be embedded, this message is replaced with the actual reason.
 */
final class EmbeddingRestrictionMessage implements MiddlewareInterface
{
    private const CORE_LABEL
        = 'LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:online_media.error.invalid_url';
    private const LABEL
        = 'LLL:EXT:ayacoo_soundcloud/Resources/Private/Language/locallang.xlf:error.embedding_not_allowed';

    public function __construct(
        private readonly EmbeddingRestrictionRegistry $embeddingRestrictionRegistry,
        private readonly FlashMessageService $flashMessageService,
        private readonly StreamFactoryInterface $streamFactory
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!$this->embeddingRestrictionRegistry->isRestricted()) {
            return $response;
        }

        $route = $request->getAttribute('route');
        $routeIdentifier = $route instanceof Route ? $route->getOption('_identifier') : null;

        // "Add media by URL" in records
        if ($routeIdentifier === 'ajax_online_media_create') {
            return $this->replaceJsonError($response);
        }
        // "Add media by URL" in the element browser
        if ($routeIdentifier === 'online_media') {
            $this->replaceFlashMessage();
        }
        return $response;
    }

    private function replaceJsonError(ResponseInterface $response): ResponseInterface
    {
        $data = json_decode((string)$response->getBody(), true);
        if (!is_array($data) || !isset($data['error'])) {
            return $response;
        }
        $data['error'] = $this->getLanguageService()->sL(self::LABEL);
        return $response->withBody($this->streamFactory->createStream(json_encode($data, JSON_THROW_ON_ERROR)));
    }

    private function replaceFlashMessage(): void
    {
        $coreMessage = $this->getLanguageService()->sL(self::CORE_LABEL);
        $queue = $this->flashMessageService->getMessageQueueByIdentifier();
        $messages = $queue->getAllMessagesAndFlush();
        foreach (array_reverse($messages) as $message) {
            if ($message->getMessage() === $coreMessage) {
                $message->setMessage($this->getLanguageService()->sL(self::LABEL));
                break;
            }
        }
        // In TYPO3 v13 addMessage() only accepts a single message
        foreach ($messages as $message) {
            $queue->addMessage($message);
        }
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
