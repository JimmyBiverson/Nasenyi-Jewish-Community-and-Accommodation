<x-mail::message>
# {{ $contact->channel === \App\Models\ContactMessage::ACCOMMODATION ? 'New accommodation enquiry' : 'New community website message' }}

**From** {{ $contact->name }} ({{ $contact->email }})

@if($contact->enquiry_reference)
**Enquiry reference** {{ $contact->enquiry_reference }}

@endif
@if($contact->phone)
**Phone** {{ $contact->phone }}

@endif
{{ $contact->message }}

<x-mail::button :url="$recordUrl">
Open message in admin
</x-mail::button>
</x-mail::message>
