<?php

use Ayacoo\AyacooSoundcloud\Middleware\EmbeddingRestrictionMessage;

return [
    'backend' => [
        'ayacoo/ayacoo-soundcloud/embedding-restriction-message' => [
            'target' => EmbeddingRestrictionMessage::class,
            'after' => [
                'typo3/cms-backend/authentication',
            ],
        ],
    ],
];
