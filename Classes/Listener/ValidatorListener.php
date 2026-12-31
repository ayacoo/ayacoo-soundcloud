<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Listener;

use Ayacoo\AyacooSoundcloud\Crawler\SoundcloudValidator;
use Ayacoo\VideoValidator\Event\ModifyValidatorEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class ValidatorListener
{
    #[AsEventListener(identifier: 'soundcloud/validator')]
    public function setValidator(ModifyValidatorEvent $event): void
    {
        $extension = strtolower($event->getExtension());
        if ($extension === 'soundcloud') {
            $event->setValidator(GeneralUtility::makeInstance(SoundcloudValidator::class, $extension));
        }
    }
}
