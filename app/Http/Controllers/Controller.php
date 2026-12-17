<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Make sure at least this many megabytes are available, without ever
     * taking any away.
     *
     * Rendering a PDF needs more room than an ordinary request, and the
     * obvious ini_set('memory_limit', '256M') does the job in a web
     * request — a process that serves one request and exits. Under the
     * test runner the same line lowers the ceiling for everything that
     * runs after it, and a long suite then dies of a memory limit a report
     * route set hours earlier.
     *
     * So the limit is read first and only ever raised. An unlimited
     * process (-1) is left alone.
     *
     * @param int $mb
     */
    protected function needMemory($mb)
    {
        $current = trim((string) ini_get('memory_limit'));

        if ($current === '-1') {
            return;
        }

        $unit  = strtolower(substr($current, -1));
        $bytes = (int) $current;

        if ($unit === 'g') {
            $bytes *= 1024 * 1024 * 1024;
        } elseif ($unit === 'm') {
            $bytes *= 1024 * 1024;
        } elseif ($unit === 'k') {
            $bytes *= 1024;
        }

        if ($bytes < $mb * 1024 * 1024) {
            ini_set('memory_limit', $mb . 'M');
        }
    }
}
