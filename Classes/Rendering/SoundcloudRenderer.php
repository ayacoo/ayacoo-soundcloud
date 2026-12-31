<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Rendering;

use Ayacoo\AyacooSoundcloud\Event\ModifySoundcloudOutputEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperInterface;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\Rendering\FileRendererInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Configuration\Exception\NoServerRequestGivenException;

/**
 * Soundcloud renderer class
 */
class SoundcloudRenderer implements FileRendererInterface
{
    /**
     * Matches exactly one iframe from SoundCloud with harmless attributes, as delivered by the oEmbed API.
     * No attribute value can contain ' src=', the privacy replacement in render() relies on that.
     */
    private const SOUNDCLOUD_IFRAME_PATTERN = '%^<iframe(?:'
        . '\s+src="https://(?:[a-z0-9-]+\.)*soundcloud\.com(?:[/?][^\s"<>]*)?"'
        . '|\s+(?:width|height|scrolling|frameborder|allow|allowfullscreen|loading|title)="[^"<>=]*"'
        . '|\s+allowfullscreen(?=[\s/>])'
        . ')*\s*(?:/>|>\s*</iframe>)$%iD';

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ConfigurationManager $configurationManager
    ) {
    }

    /**
     * @var OnlineMediaHelperInterface|false
     */
    protected $onlineMediaHelper;

    /**
     * Returns the priority of the renderer
     * This way it is possible to define/overrule a renderer
     * for a specific file type/context.
     * For example create a video renderer for a certain storage/driver type.
     * Should be between 1 and 100, 100 is more important than 1
     *
     * @return int
     */
    public function getPriority()
    {
        return 1;
    }

    /**
     * Check if given File(Reference) can be rendered
     *
     * @param FileInterface $file File of FileReference to render
     * @return bool
     */
    public function canRender(FileInterface $file)
    {
        return ($file->getMimeType() === 'audio/soundcloud' || $file->getExtension() === 'soundcloud') &&
            $this->getOnlineMediaHelper($file) !== false;
    }

    public function render(FileInterface $file, $width, $height, array $options = [])
    {
        $output = $this->sanitizeSoundcloudHtml((string)($file->getProperty('soundcloud_html') ?? ''));
        if ($this->getPrivacySetting()) {
            $output = (string)preg_replace('/\ssrc=/i', ' data-name="iframe-soundcloud" data-src=', $output);
        }

        $modifySoundcloudOutputEvent = $this->eventDispatcher->dispatch(
            new ModifySoundcloudOutputEvent($output)
        );
        return $modifySoundcloudOutputEvent->getOutput();
    }

    /**
     * The metadata field can be written via DataHandler, "readOnly" in TCA only affects the form.
     * Everything that is not a plain SoundCloud iframe is therefore dropped instead of being rendered.
     */
    protected function sanitizeSoundcloudHtml(string $html): string
    {
        $html = trim($html);
        return preg_match(self::SOUNDCLOUD_IFRAME_PATTERN, $html) === 1 ? $html : '';
    }

    /**
     * Get online media helper
     *
     * @return false|OnlineMediaHelperInterface
     */
    protected function getOnlineMediaHelper(FileInterface $file)
    {
        if ($this->onlineMediaHelper === null) {
            $orgFile = $file;
            if ($orgFile instanceof FileReference) {
                $orgFile = $orgFile->getOriginalFile();
            }
            if ($orgFile instanceof File) {
                $this->onlineMediaHelper = GeneralUtility::makeInstance(OnlineMediaHelperRegistry::class)
                    ->getOnlineMediaHelper($orgFile);
            } else {
                $this->onlineMediaHelper = false;
            }
        }
        return $this->onlineMediaHelper;
    }

    protected function getPrivacySetting(): bool
    {
        try {
            $privacy = false;
            $extbaseFrameworkConfiguration = $this->configurationManager->getConfiguration(
                ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT
            );
            $extSettings = $extbaseFrameworkConfiguration['plugin.']['tx_ayacoosoundcloud.']['settings.'] ?? null;
            if (is_array($extSettings)) {
                $privacy = (bool)($extSettings['privacy'] ?? false);
            }
            return $privacy;
        } catch (NoServerRequestGivenException) {
            return false;
        }
    }
}
