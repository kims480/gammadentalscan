<?php

namespace App\Http\Controllers;

/** Serves the installable-app files (service worker + manifest). */
class PwaController extends Controller
{
    public function worker()
    {
        return response(file_get_contents(resource_path('pwa/sw.js')), 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'no-cache, max-age=0',       // browsers re-check it on every visit
            'Service-Worker-Allowed' => '/dashboard/',
        ]);
    }

    public function manifest()
    {
        $clinic = config('sync.enabled') && config('sync.role') === 'clinic';
        return response()->json([
            'name' => $clinic ? 'Gamma Dental Scan - Clinic' : 'Gamma Dental Scan',
            'short_name' => $clinic ? 'Gamma Clinic' : 'Gamma Scan',
            'description' => 'Gamma Dental Radiology Center: requests, patients and results',
            'start_url' => '/dashboard/',
            'scope' => '/dashboard/',
            'display' => 'standalone',
            'background_color' => '#0b3d1e',
            'theme_color' => '#1b5e20',
            'icons' => [
                ['src' => '/android-chrome-192x192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json; charset=UTF-8']);
    }
}
