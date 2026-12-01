<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Skill directory
    |--------------------------------------------------------------------------
    |
    | Root directory the SkillLoader scans for installed skills. Every skill
    | is installed as a subdirectory named after its id. Directories that
    | start with a dot (e.g. ".staging") are ignored during discovery.
    |
    | Point this at a mounted volume when the application itself runs inside
    | a container, so installed skills survive redeploys.
    |
    */

    'path' => env('SKILLS_PATH', base_path('skills')),

    'marketplace' => [

        /*
        |----------------------------------------------------------------------
        | Marketplace repository
        |----------------------------------------------------------------------
        |
        | The GitHub repository that acts as the skill marketplace, in
        | "owner/name" form. Skills are read through the public GitHub REST
        | API and raw.githubusercontent.com, so no API token is required
        | (unauthenticated API calls are limited to 60 per hour per IP).
        |
        */

        'repository' => env('SKILLS_MARKETPLACE_REPOSITORY', 'EuroNyxi/skills'),

        'branch' => env('SKILLS_MARKETPLACE_BRANCH', 'main'),

        /*
        |----------------------------------------------------------------------
        | Cache lifetime of the catalogue in seconds. A cached catalogue
        | keeps the UI usable even while the repository is unreachable.
        |
        */

        'cache_ttl' => env('SKILLS_MARKETPLACE_CACHE_TTL', 600),

        'timeout' => 10,

    ],

    /*
    |--------------------------------------------------------------------------
    | Local skill import
    |--------------------------------------------------------------------------
    |
    | Limits applied when a skill is sideloaded from a zip archive or a
    | local directory. They bound the number of files and the total
    | uncompressed size of an imported skill.
    |
    */

    'import' => [

        'max_files' => env('SKILLS_IMPORT_MAX_FILES', 200),

        'max_bytes' => env('SKILLS_IMPORT_MAX_BYTES', 2097152),

    ],
];
