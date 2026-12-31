<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Tests\Unit\Listener;

use Ayacoo\AyacooSoundcloud\Listener\VideoOverviewExtensionsListener;
use Ayacoo\VideoValidator\Event\ModifyVideoOverviewExtensionsEvent;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class VideoOverviewExtensionsListenerTest extends UnitTestCase
{
    #[Test]
    public function soundcloudIsAddedToOverview(): void
    {
        $event = new ModifyVideoOverviewExtensionsEvent(['youtube'], ['youtube', 'soundcloud']);

        (new VideoOverviewExtensionsListener())($event);

        self::assertSame(['youtube', 'soundcloud'], $event->getExtensions());
        self::assertSame(['soundcloud' => 'mimetypes-media-image-soundcloud'], $event->getIconMap());
    }
}
