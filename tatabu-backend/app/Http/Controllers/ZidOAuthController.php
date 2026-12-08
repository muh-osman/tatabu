<?php

namespace App\Http\Controllers;

use App\Services\Zid\ZidApiException;
use App\Services\Zid\ZidOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ZidOAuthController extends Controller
{
    public function __construct(private readonly ZidOAuthService $oauth) {}

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()->away($this->oauth->frontendRedirect('error', 'تم إلغاء الربط من زد.'));
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()->away($this->oauth->frontendRedirect('error', 'استجابة زد غير مكتملة.'));
        }

        $state = (string) $request->query('state', '');
        $payload = $state !== '' ? $this->oauth->pullState($state) : null;

        if ($state !== '' && ! $payload) {
            return redirect()->away($this->oauth->frontendRedirect('error', 'انتهت صلاحية جلسة الربط. أعد المحاولة.'));
        }

        try {
            $this->oauth->connectFromCallback($code, isset($payload['user_id']) ? (int) $payload['user_id'] : null);
        } catch (ZidApiException $e) {
            return redirect()->away($this->oauth->frontendRedirect('error', $e->getMessage()));
        }

        return redirect()->away($this->oauth->frontendRedirect('connected'));
    }
}
