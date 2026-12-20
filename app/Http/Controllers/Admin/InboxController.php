<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendAccommodationEnquiryAcknowledgement;
use App\Models\ContactMessage;
use App\Services\ContactReplies;
use App\Services\WebsiteAlerts;
use App\Support\AccommodationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InboxController extends Controller
{
    public function pulse(Request $request): JsonResponse
    {
        $this->inbox($request);

        return response()->json([
            'unread' => WebsiteAlerts::unreadCount(WebsiteAlerts::ACCOMMODATION_KINDS),
            'website' => WebsiteAlerts::recent(5, WebsiteAlerts::ACCOMMODATION_KINDS)->map(fn ($alert) => [
                'label' => $alert->label, 'url' => WebsiteAlerts::url($alert), 'delivery' => $alert->delivery,
                'time' => AnalyticsController::time($alert->created_at).' EAT',
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View
    {
        $inbox = $this->inbox($request);

        return view('admin.inbox.index', [
            'inbox' => $inbox,
            'messages' => ContactMessage::where('channel', $inbox['channel'])->latest('id')->paginate(25),
        ]);
    }

    public function show(Request $request, ContactMessage $message): View
    {
        $inbox = $this->inbox($request, $message);
        $replies = ContactReplies::history(['contact_message_id' => $message->id]);

        return view('admin.inbox.show', compact('message', 'inbox', 'replies'));
    }

    public function update(Request $request, ContactMessage $message): RedirectResponse
    {
        $inbox = $this->inbox($request, $message);
        $message->read_at = $message->read_at ? null : now();
        DB::transaction(function () use ($message, $inbox): void {
            $message->save();
            DB::table('website_alerts')->where('kind', $inbox['alert'])->where('record_id', $message->id)
                ->update(['read_at' => $message->read_at]);
        });

        return to_route($inbox['route'].'.show', $message)->with('status', 'Message status updated.');
    }

    public function reply(Request $request, ContactMessage $message): RedirectResponse
    {
        $inbox = $this->inbox($request, $message);
        ContactReplies::submit($request, ['contact_message_id' => $message->id]);

        return to_route($inbox['route'].'.show', $message)->with('status', 'Reply queued for delivery.');
    }

    public function resendEnquiryReference(Request $request, ContactMessage $message): RedirectResponse
    {
        $inbox = $this->inbox($request, $message);
        SendAccommodationEnquiryAcknowledgement::dispatch($message->id);

        return to_route($inbox['route'].'.show', $message)->with('status', 'Enquiry reference email queued for delivery.');
    }

    public function findEnquiry(Request $request): RedirectResponse
    {
        $inbox = $this->inbox($request);
        $data = $request->validate(['enquiry_reference' => ['required', 'string', 'regex:/\AENQ-[0-9a-f]{24}\z/i']]);
        $message = ContactMessage::where('channel', $inbox['channel'])->where('enquiry_reference', Str::upper($data['enquiry_reference']))->first();

        return $message === null
            ? to_route($inbox['route'].'.index')->withErrors(['enquiry_reference' => 'No enquiry matches that reference.'])
            : to_route($inbox['route'].'.show', $message);
    }

    public function destroy(Request $request, ContactMessage $message): RedirectResponse
    {
        $inbox = $this->inbox($request, $message);
        DB::transaction(function () use ($message, $inbox): void {
            $message->delete();
            DB::table('website_alerts')->where('kind', $inbox['alert'])->where('record_id', $message->id)->delete();
        });

        return to_route($inbox['route'].'.index')->with('status', 'Message deleted.');
    }

    private function inbox(Request $request, ?ContactMessage $message = null): array
    {
        $accommodation = $request->routeIs('admin.accommodation.enquiries.*');
        if ($accommodation) {
            abort_unless(AccommodationAccess::can($request->user(), 'manager', 'reception'), 403);
        }

        $channel = $accommodation ? ContactMessage::ACCOMMODATION : ContactMessage::WEBSITE;
        abort_if($message !== null && $message->channel !== $channel, 404);

        return [
            'channel' => $channel,
            'alert' => $accommodation ? 'quotation' : 'contact',
            'route' => $accommodation ? 'admin.accommodation.enquiries' : 'admin.inbox',
            'title' => $accommodation ? 'Accommodation enquiries' : 'Website contact inbox',
            'sender' => $accommodation ? 'Nasenyi Accommodation' : 'Nasenyi Jewish Community',
        ];
    }
}
