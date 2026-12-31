<?php

declare(strict_types=1);

namespace Ayacoo\AyacooSoundcloud\Service;

use TYPO3\CMS\Core\SingletonInterface;

/**
 * Remembers during a request that SoundCloud refused to embed a track.
 *
 * Online media helpers can only return null for a rejected URL. The reason is stored here,
 * so that the backend can show a suitable message.
 */
class EmbeddingRestrictionRegistry implements SingletonInterface
{
    private bool $restricted = false;

    public function markAsRestricted(): void
    {
        $this->restricted = true;
    }

    public function isRestricted(): bool
    {
        return $this->restricted;
    }
}
