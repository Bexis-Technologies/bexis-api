<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Waitlist\Actions\ExportWaitlistCsv;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /admin/waitlist/export - authenticated admin CSV download.
 *
 * Route middleware already enforces session auth and the admin gate. This
 * controller only opens the stream and writes rows produced by the action.
 */
final class ExportWaitlistController extends Controller
{
    public function __invoke(ExportWaitlistCsv $export): StreamedResponse
    {
        $filename = 'waitlist-export-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($export): void {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                return;
            }

            foreach ($export->execute() as $row) {
                // PHP 8.4 deprecates the default escape sequence; an empty
                // escape keeps RFC 4180 behaviour and silences the warning.
                fputcsv($file, $row, ',', '"', '');
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
