<?php

return ['currency' => 'MZN', 'timezone' => 'Africa/Maputo', 'password_min_length' => 12, 'recovery_minutes' => 30,
    // MVL-D: customers' Wi-Fi networks (CIDR, comma separated); from them only the table menu is reachable.
    'customer_networks' => env('MVL_CLIENT_NETWORKS', '')];
