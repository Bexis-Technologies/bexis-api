<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Initial Super Admin
    |--------------------------------------------------------------------------
    |
    | Used only by Database\Seeders\AdminSeeder. Leave both email and password
    | unset to skip creating an admin account (local development, CI). Never
    | commit real values; set them per environment.
    |
    */

    'email' => env('ADMIN_EMAIL'),

    'name' => env('ADMIN_NAME', 'Bexis Admin'),

    'password' => env('ADMIN_PASSWORD'),

];
