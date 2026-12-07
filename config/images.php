<?php

return [
    // Optional extra public asset roots, separated by the platform path separator.
    // The Nuxt public folder is a sibling project in the local XAMPP setup.
    'additional_roots' => array_values(array_filter(array_map(
        static fn (string $path): string => rtrim($path, '/\\'),
        explode(PATH_SEPARATOR, (string) env('IMAGE_ADDITIONAL_ROOTS', implode(PATH_SEPARATOR, [
            base_path('../newsportalfrontend/public'),
            base_path('../deus-nuxt/public'),
        ])))
    ))),
];
