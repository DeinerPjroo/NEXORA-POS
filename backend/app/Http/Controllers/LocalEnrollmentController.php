<?php

namespace App\Http\Controllers;

use App\Domains\Identity\LocalEnrollment;
use Illuminate\Http\Request;

final class LocalEnrollmentController
{
    public function request(Request $r, LocalEnrollment $s)
    {
        return response()->json($s->request($r, $r->all()))->header('Cache-Control', 'no-store');
    }

    public function complete(Request $r, LocalEnrollment $s)
    {
        return response()->json($s->complete($r, $r->all()))->header('Cache-Control', 'no-store');
    }

    public function status(Request $r, LocalEnrollment $s)
    {
        return response()->json($s->status($r, $r->all()))->header('Cache-Control', 'no-store');
    }

    public function index(Request $r, LocalEnrollment $s)
    {
        return response()->json(['data' => $s->listing($r)])->header('Cache-Control', 'no-store');
    }

    public function decide(Request $r, LocalEnrollment $s)
    {
        return response()->json($s->decide($r, $r->all()))->header('Cache-Control', 'no-store');
    }
}
