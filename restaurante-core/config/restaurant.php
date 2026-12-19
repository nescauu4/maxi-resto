<?php

return ['currency' => 'MZN', 'timezone' => 'Africa/Maputo', 'password_min_length' => 12, 'recovery_minutes' => 30,
    // MVL-D: customers' Wi-Fi networks (CIDR, comma separated); from them only the table menu is reachable.
    'customer_networks' => env('MVL_CLIENT_NETWORKS', ''),
    // DEV-B: largest TV files accepted (MB) and how long a TV without the server keeps showing prices (minutes).
    'tv_image_max_mb' => (int) env('TV_IMAGE_MAX_MB', 10), 'tv_video_max_mb' => (int) env('TV_VIDEO_MAX_MB', 60),
    'tv_menu_max_age_minutes' => (int) env('TV_MENU_MAX_AGE_MINUTES', 720)];
