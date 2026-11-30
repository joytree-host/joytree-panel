<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Pterodactyl\Models\StoreListing;
use Pterodactyl\Facades\Activity;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;

/**
 * Joytree: the admin side of the community store. Listings wait here until somebody has looked at them.
 */
class StoreListingController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [StoreListing::PENDING, StoreListing::APPROVED, StoreListing::REJECTED], true)
            ? $request->query('status')
            : StoreListing::PENDING;

        return view('admin.listings.index', [
            'status' => $status,
            'listings' => StoreListing::query()->with('user')->where('status', $status)->orderByDesc('id')->paginate(25)->withQueryString(),
            'counts' => StoreListing::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function approve(StoreListing $listing): RedirectResponse
    {
        $listing->update(['status' => StoreListing::APPROVED, 'reject_reason' => null, 'reviewed_at' => now()]);

        Activity::event('admin:store.approve')->property(['listing' => $listing->id, 'name' => $listing->name])->log();
        $this->alert->success('"' . $listing->name . '" is now shown in the store.')->flash();

        return redirect()->route('admin.listings');
    }

    public function reject(Request $request, StoreListing $listing): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:3|max:255']);

        $listing->update(['status' => StoreListing::REJECTED, 'reject_reason' => trim($data['reason']), 'reviewed_at' => now()]);

        Activity::event('admin:store.reject')->property(['listing' => $listing->id, 'name' => $listing->name])->log();
        $this->alert->success('"' . $listing->name . '" was rejected. The author can see the reason and send it again.')->flash();

        return redirect()->route('admin.listings');
    }

    public function destroy(StoreListing $listing): RedirectResponse
    {
        $listing->deleteFiles();
        $listing->delete();

        Activity::event('admin:store.delete')->property(['listing' => $listing->id, 'name' => $listing->name])->log();
        $this->alert->success('The listing was deleted.')->flash();

        return redirect()->route('admin.listings');
    }
}
