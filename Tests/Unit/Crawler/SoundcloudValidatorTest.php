<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Tests\Unit\Crawler;

use Ayacoo\AyacooSoundcloud\Crawler\SoundcloudValidator;
use Ayacoo\VideoValidator\Service\Validator\AbstractVideoValidator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SoundcloudValidatorTest extends UnitTestCase
{
    private SoundcloudValidator $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new SoundcloudValidator('soundcloud');
    }

    #[Test]
    public function isAbstractVideoValidator(): void
    {
        self::assertInstanceOf(AbstractVideoValidator::class, $this->subject);
    }

    #[Test]
    public function buildUrl(): void
    {
        $mediaId = 'arminvanbuuren/take-me-home';
        self::assertSame('https://soundcloud.com/' . $mediaId, $this->subject->buildUrl($mediaId));
    }

    #[Test]
    public function getOEmbedUrlWithDefaultFormat(): void
    {
        $mediaId = 'arminvanbuuren/take-me-home';
        $expectedUrl = 'https://soundcloud.com/oembed?format=json&url=https://soundcloud.com/' . $mediaId;
        self::assertSame($expectedUrl, $this->subject->getOEmbedUrl($mediaId));
    }

    #[Test]
    public function getOEmbedUrlWithXmlFormat(): void
    {
        $mediaId = 'arminvanbuuren/take-me-home';
        $format = 'xml';
        $expectedUrl = 'https://soundcloud.com/oembed?format=' . $format . '&url=https://soundcloud.com/' . $mediaId;
        self::assertSame($expectedUrl, $this->subject->getOEmbedUrl($mediaId, $format));
    }
}
