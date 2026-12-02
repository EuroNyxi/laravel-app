<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sandbox Shell
    |--------------------------------------------------------------------------
    |
    | Configuration for the sandboxed shell execution used by agents.
    | Commands run inside an ephemeral Docker container with resource
    | limits and a per-agent workspace. See docs/sandbox.md for the
    | full threat model and boundaries.
    |
    */

    // Global kill switch. The shell tool is only exposed to the model
    // when this is true AND the agent configuration enables it
    // (configuration.shell).
    'enabled' => env('SANDBOX_ENABLED', false),

    // Image the sandboxed commands run in.
    'image' => env('SANDBOX_IMAGE', 'alpine:3.21'),

    // Docker network the sandbox container is attached to.
    // 'none' means the sandbox has no network access at all.
    'network' => env('SANDBOX_NETWORK', 'none'),

    // Mount the host timezone database read-only into the sandbox so
    // TZ-aware commands work (the default alpine image ships without
    // tzdata and the sandbox has no network to install it).
    'mount_zoneinfo' => env('SANDBOX_MOUNT_ZONEINFO', true),
    'zoneinfo_path' => env('SANDBOX_ZONEINFO_PATH', '/usr/share/zoneinfo'),

    // Resource limits.
    'memory_limit' => env('SANDBOX_MEMORY_LIMIT', '256m'),
    'cpu_limit' => env('SANDBOX_CPU_LIMIT', '0.5'),
    'pids_limit' => (int) env('SANDBOX_PIDS_LIMIT', 64),
    'timeout_seconds' => (int) env('SANDBOX_TIMEOUT_SECONDS', 60),

    // Maximum number of characters of command output fed back into
    // the chat (longer output is truncated).
    'max_output_chars' => (int) env('SANDBOX_MAX_OUTPUT_CHARS', 20000),

    // Base directory of the per-agent workspaces. Null means the app's
    // storage path (storage/app/sandboxes). When the app itself runs
    // inside a container, set this to the path visible to the Docker
    // daemon on the host.
    'workspace_base_path' => env('SANDBOX_WORKSPACE_BASE_PATH'),
];
