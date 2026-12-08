<?php

// Copy to config.php and fill in.
return [
    // Folder for the scan files. Keep it OUTSIDE the web folder, on the big disk. Back it up.
    'root' => 'D:/GammaScanFiles',

    // Shared secret, 32+ random characters. Put the same value in ONPREM_SECRET on the website.
    'secret' => '',

    // The website that is allowed to upload to and read from this server.
    'origins' => ['https://gamma-dental-scan.dandywaves.com'],
];
