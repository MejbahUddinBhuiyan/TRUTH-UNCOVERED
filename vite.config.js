import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

import {
    mkdirSync,
    copyFileSync,
    writeFileSync,
} from 'node:fs';

import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('.', import.meta.url));

// Copied without bundling so the public offline shell has stable module URLs.
const offlineModules = [
    'storage.js', 'association.js', 'dashboard.js', 'workspace.js', 'i18n.js',
    'workspace-view.js', 'dialogs.js', 'session.js', 'sync.js', 'sync-panel.js', 'pwa.js', 'notifications.js',
    'simple.js', 'simple-storage.js', 'simple-sync.js', 'simple-view.js', 'simple-i18n.js', 'online-bridge.js',
];

function offlineAssets() {
    return {
        name: 'truth-uncovered-offline-assets',

        apply: 'build',

        closeBundle() {
            const destination = `${root}/public/build/offline`;

            mkdirSync(destination, {
                recursive: true,
            });

            for (const file of offlineModules) {
                copyFileSync(
                    file === 'pwa.js' ? `${root}/resources/js/pwa.js` : `${root}/resources/js/offline/${file}`,
                    `${destination}/${file}`,
                );
            }

            const reference = execFileSync(
                'php',
                [
                    '-r',
                    `
                    require 'vendor/autoload.php';
                    $result = [
                        'divisions' => (require 'config/bangladesh.php')['divisions'],
                        'bribe_amount_categories' => App\\Rules\\BribeAmount::CATEGORIES,
                        'labels' => [],
                    ];

                    foreach (['en', 'bn'] as $locale) {
                        $reports = require "lang/$locale/report_making.php";
                        $trust = require "lang/$locale/trust.php";

                        $result['labels'][$locale] = [
                            'fields' => $reports['fields'],
                            'categories' => $reports['categories'],
                            'identity_modes' => $reports['identity_modes'],
                            'division_names' => $trust['division_names'] ?? [],
                            'district_names' => $trust['district_names'] ?? [],
                        ];
                    }

                    echo json_encode(
                        $result,
                        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                    );
                    `,
                ],
                {
                    cwd: root,
                    encoding: 'utf8',
                },
            );

            writeFileSync(
                `${destination}/reference.json`,
                reference,
                'utf8',
            );

            console.log(
                'Truth Uncovered: Offline assets generated.',
            );
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),

        tailwindcss(),

        offlineAssets(),
    ],
});
