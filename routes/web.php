<?php

declare(strict_types=1);

use App\Domain\Waitlist\Models\WaitlistEntry;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Routes for the Filament admin panel and any other web-facing pages.
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);

Route::get('/waitlist/export', function () {
    $entries = WaitlistEntry::orderBy('created_at', 'desc')->get();

    $headers = [
        'Content-Type' => 'text/csv',
        'Content-Disposition' => 'attachment; filename="waitlist-export-' . now()->format('Y-m-d') . '.csv"',
    ];

    $callback = function () use ($entries) {
        $file = fopen('php://output', 'w');

        fputcsv($file, ['Name', 'Email', 'Type', 'Company', 'Signed Up']);

        foreach ($entries as $entry) {
            fputcsv($file, [
                $entry->name,
                $entry->email,
                $entry->type instanceof \BackedEnum ? $entry->type->value : $entry->type,
                $entry->company,
                $entry->created_at?->format('M j, Y g:i A'),
            ]);
        }

        fclose($file);
    };

    return response()->stream($callback, 200, $headers);
});


