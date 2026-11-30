<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OpenNotificationController extends Controller
{
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();

        // Only the signed-in user's own notifications.
        $record = $user->notifications()->whereKey($notification)->first();

        if ($record === null) {
            return redirect()->route('dashboard')->with('status', 'That notification is no longer available.');
        }

        $record->markAsRead();

        // Only ever redirect within DocuMind: a path, never another site.
        $url = (string) ($record->data['url'] ?? '');

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return redirect()->route('dashboard');
        }

        $businessId = $record->data['business_id'] ?? null;

        if ($businessId !== null && $businessId !== $user->current_business_id) {
            $business = Business::query()->find($businessId);

            if ($business === null || ! $user->belongsToBusiness($business)) {
                return redirect()->route('dashboard')->with('status', "You're no longer a member of that business.");
            }

            $user->switchBusiness($business);
        }

        return redirect($url);
    }
}
