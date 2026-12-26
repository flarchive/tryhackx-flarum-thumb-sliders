<?php

use Flarum\Settings\SettingsRepositoryInterface;

return [
    'up' => function () {
        /** @var SettingsRepositoryInterface $settings */
        $settings = resolve(SettingsRepositoryInterface::class);

        $old = $settings->get('tryhackx-thumb-sliders.avatar_mode');

        $map = [
            'none' => 'show',
            'with_image' => 'with_image',
            'always' => 'always',
        ];

        $new = $map[(string) $old] ?? null;

        if ($new === null) {
            return;
        }

        if ($settings->get('tryhackx-avatars.mode_desktop') === null) {
            $settings->set('tryhackx-avatars.mode_desktop', $new);
        }

        if ($settings->get('tryhackx-avatars.mode_mobile') === null) {
            $settings->set('tryhackx-avatars.mode_mobile', $new);
        }
    },

    'down' => function () {
    },
];
