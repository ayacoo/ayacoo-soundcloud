<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Crawler;

use Ayacoo\AyacooSoundcloud\Helper\SoundcloudHelper;
use Ayacoo\VideoValidator\Service\Validator\AbstractVideoValidator;
use Ayacoo\VideoValidator\Service\Validator\AbstractVideoValidatorInterface;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class SoundcloudValidator extends AbstractVideoValidator implements AbstractVideoValidatorInterface
{
    private const SOUNDCLOUD_URL = 'https://soundcloud.com/';

    private SoundcloudHelper $soundcloudHelper;

    public function __construct(string $extension)
    {
        $this->soundcloudHelper = GeneralUtility::makeInstance(SoundcloudHelper::class, $extension);
    }

    /**
     * Get oEmbed data url
     * We use here the function 1:1 from the SoundcloudHelper, since this is unfortunately not public
     *
     * @param string $mediaId
     * @param string $format
     * @return string
     */
    public function getOEmbedUrl(string $mediaId, string $format = 'json'): string
    {
        return trim(sprintf(
            self::SOUNDCLOUD_URL . 'oembed?format=%s&url=' . self::SOUNDCLOUD_URL . '%s',
            rawurlencode($format),
            $mediaId
        ));
    }

    public function getOnlineMediaId(File $file): string
    {
        return $this->soundcloudHelper->getOnlineMediaId($file);
    }

    public function buildUrl(string $mediaId): string
    {
        return self::SOUNDCLOUD_URL . $mediaId;
    }
}
