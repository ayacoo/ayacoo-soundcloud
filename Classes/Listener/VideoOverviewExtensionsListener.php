<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Listener;

use Ayacoo\VideoValidator\Event\ModifyVideoOverviewExtensionsEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Shows SoundCloud files in the backend overview of EXT:video_validator
 */
final class VideoOverviewExtensionsListener
{
    #[AsEventListener(identifier: 'soundcloud/videoOverviewExtensions')]
    public function __invoke(ModifyVideoOverviewExtensionsEvent $event): void
    {
        $event->addExtension('soundcloud', 'mimetypes-media-image-soundcloud');
    }
}
