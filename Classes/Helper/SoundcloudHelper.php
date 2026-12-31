<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Helper;

use Ayacoo\AyacooSoundcloud\Service\EmbeddingRestrictionRegistry;
use GuzzleHttp\Exception\TransferException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Resource\Exception\OnlineMediaAlreadyExistsException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\AbstractOEmbedHelper;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Soundcloud helper class
 */
class SoundcloudHelper extends AbstractOEmbedHelper
{
    private const SOUNDCLOUD_URL = 'https://soundcloud.com/';

    /**
     * Preview images are only fetched via HTTPS from SoundCloud and its CDN
     */
    private const PREVIEW_IMAGE_URL_PATTERN = '%^https://(?:[a-z0-9-]+\.)*(?:soundcloud|sndcdn)\.com/[^\s\\\\]*$%D';

    protected function getOEmbedUrl($mediaId, $format = 'json')
    {
        return trim(sprintf(
            self::SOUNDCLOUD_URL . 'oembed?format=' . $format . '&url=' . self::SOUNDCLOUD_URL . '%s',
            $mediaId
        ));
    }

    /**
     * Get OEmbed data
     *
     * We override the abstract function, because it does not tell us why SoundCloud provides no data:
     * status code 403 means that the author does not allow the track to be embedded
     *
     * @param string $mediaId
     * @return array|null
     */
    protected function getOEmbedData($mediaId)
    {
        try {
            $response = GeneralUtility::makeInstance(RequestFactory::class)->request(
                $this->getOEmbedUrl($mediaId),
                'GET',
                ['http_errors' => false]
            );
        } catch (TransferException) {
            return null;
        }

        if ($response->getStatusCode() === 403) {
            GeneralUtility::makeInstance(EmbeddingRestrictionRegistry::class)->markAsRestricted();
        }
        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $oEmbed = json_decode((string)$response->getBody(), true);
        return is_array($oEmbed) ? $oEmbed : null;
    }

    /**
     * Transform url to File
     *
     * We do not use transformMediaIdToFile() so that we can integrate our own handling for the title field
     * and for tracks without oEmbed data
     *
     * @param string $url
     * @return File|null null if the url is invalid or SoundCloud does not provide oEmbed data for the track
     * @throws OnlineMediaAlreadyExistsException
     */
    public function transformUrlToFile($url, Folder $targetFolder)
    {
        $audioId = $this->getAudioId($url);
        if ($audioId === null || $audioId === '' || $audioId === '0') {
            return null;
        }

        $file = $this->findExistingFileByOnlineMediaId($audioId, $targetFolder, $this->extension);
        if ($file !== null) {
            throw new OnlineMediaAlreadyExistsException($file, 1695236851);
        }

        // Without oEmbed data (e.g. embedding disabled, track private or deleted) the file could never be rendered
        $oEmbed = $this->getOEmbedData($audioId);
        if ($oEmbed === null) {
            return null;
        }

        // no existing file create new
        $fileName = $audioId . '.' . $this->extension;
        $title = $this->handleSoundcloudTitle($oEmbed['title'] ?? '');
        if ($title !== '' && $title !== '0') {
            $fileName = $title . '.' . $this->extension;
        }
        return $this->createNewFile($targetFolder, $fileName, $audioId);
    }

    public function getPublicUrl(File $file, $relativeToCurrentScript = false)
    {
        // @deprecated $relativeToCurrentScript since v11, will be removed in TYPO3 v12.0
        $audioId = $this->getOnlineMediaId($file);

        return sprintf(self::SOUNDCLOUD_URL . '%s', $audioId);
    }

    public function getPreviewImage(File $file)
    {
        $properties = $file->getProperties();
        $previewImageUrl = trim($properties['soundcloud_thumbnail_url'] ?? '');

        // The metadata field can be written via DataHandler, "readOnly" in TCA only affects the form.
        // Never pass foreign URLs or local paths to GeneralUtility::getUrl(), get preview from soundcloud instead.
        if (!$this->isAllowedPreviewImageUrl($previewImageUrl)) {
            $oEmbed = $this->getOEmbedData($this->getOnlineMediaId($file));
            $previewImageUrl = (string)($oEmbed['thumbnail_url'] ?? '');
        }

        $audioId = $this->getOnlineMediaId($file);
        $temporaryFileName = $this->getTempFolderPath() . 'soundcloud_' . md5($audioId) . '.jpg';

        if ($this->isAllowedPreviewImageUrl($previewImageUrl)) {
            $previewImage = GeneralUtility::getUrl($previewImageUrl);
            file_put_contents($temporaryFileName, $previewImage);
            GeneralUtility::fixPermissions($temporaryFileName);
            return $temporaryFileName;
        }

        return '';
    }

    /**
     * Get meta data for OnlineMedia item
     * Using the meta data from oEmbed
     *
     * @return array with metadata
     */
    public function getMetaData(File $file)
    {
        $metaData = [];

        $oEmbed = $this->getOEmbedData($this->getOnlineMediaId($file));
        if ($oEmbed !== null) {
            $metaData['width'] = (int)$oEmbed['width'];
            // We only get the value "100%" from the oEmbed query
            // The 225 pixels come from the 16:9 format at 400 pixels
            $metaData['height'] = 225;
            if ($file->getProperty('title') !== '') {
                $metaData['title'] = $this->handleSoundcloudTitle($oEmbed['title'] ?? '');
            }
            $metaData['author'] = $oEmbed['author_name'] ?? '';
            $metaData['soundcloud_html'] = $oEmbed['html'] ?? '';
            $metaData['soundcloud_thumbnail_url'] = $oEmbed['thumbnail_url'] ?? '';
            $metaData['soundcloud_author_url'] = $oEmbed['author_url'] ?? '';
        }

        return $metaData;
    }

    protected function isAllowedPreviewImageUrl(string $url): bool
    {
        return preg_match(self::PREVIEW_IMAGE_URL_PATTERN, $url) === 1;
    }

    protected function handleSoundcloudTitle(string $title): string
    {
        return trim(mb_substr(strip_tags($title), 0, 255));
    }

    protected function getAudioId(string $url): ?string
    {
        $audioId = null;
        // Try to get the Soundcloud code from given url.
        // https://www.soundcloud.com/<username>/<path_segment>?parameter # Audio detail URL
        if (preg_match('%(?:.*)soundcloud\.com\/([a-z.\-_0-9]*)\/([a-z.\-_0-9]*)%i', $url, $match)) {
            $audioId = $match[1] . '/' . $match[2];
        }
        return $audioId;
    }
}
