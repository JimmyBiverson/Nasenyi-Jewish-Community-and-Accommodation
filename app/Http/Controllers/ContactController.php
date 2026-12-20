<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\ContentEntry;
use App\Services\WebsiteAlerts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function show(): View
    {
        return view('site.contact', [
            'entry' => ContentEntry::published()->where('type', 'page')->where('slug', 'contact-us')->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fields = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'message' => ['required', 'string', 'max:5000'],
            'website' => ['prohibited'],
        ]);

        $message = ContactMessage::create([
            'channel' => ContactMessage::WEBSITE,
            'name' => $fields['first_name'].' '.$fields['last_name'],
            'email' => $fields['email'],
            'message' => $fields['message'],
        ]);

        WebsiteAlerts::record('contact', $message->id, 'submitted', 'New contact message');

        return to_route('site.contact')->with('contact_status', 'Thank you. Your message was saved in the community inbox.');
    }
}
