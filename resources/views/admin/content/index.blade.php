@extends('admin.layout')
@section('title', $type === 'post' ? 'Posts' : 'Pages')
@section('main')
    <header class="page-head">
        <h1>{{ $type === 'post' ? 'Posts' : 'Pages' }}</h1>
        <div class="actions">
            @if($type === 'post' && auth()->user()->role === 'admin')<a class="button ghost" href="{{ route('admin.blog-display') }}">Blog display</a>@endif
            <a class="button" href="{{ route('admin.content.create', ['type' => $type]) }}">New {{ $type }}</a>
        </div>
    </header>
    <section class="panel">
        <form class="toolbar" action="{{ route('admin.content.index') }}" method="get" role="search">
            <input type="hidden" name="type" value="{{ $type }}">
            <label class="label" for="content-search">Title</label>
            <div><input id="content-search" name="q" type="search" value="{{ $search }}"></div>
            <select name="state" aria-label="Publishing status">
                @foreach(['' => 'All statuses', 'published' => 'Published', 'draft' => 'Drafts', 'scheduled' => 'Scheduled', 'trash' => 'Trash'] as $value => $label)
                    <option value="{{ $value }}" @selected($state === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="ghost" type="submit">Filter</button>
        </form>
        @if($entries->isEmpty())
            <p class="subtle">No {{ $type === 'post' ? 'posts' : 'pages' }} found.</p>
        @else
            @if($type === 'post')
                <form id="bulk-posts" class="toolbar" method="post" action="{{ route('admin.content.bulk') }}">
                    @csrf <select name="action" aria-label="Bulk action" required>
                        <option value="">Bulk action</option>
                        @if($state === 'trash')<option value="restore">Restore</option>
                        @else<option value="draft">Unpublish</option><option value="publish">Publish now</option><option value="trash">Move to trash</option>@endif
                    </select><button type="submit" class="ghost">Apply to selected</button>
                </form>
            @endif
            <div class="table-scroll"><table>
                <thead><tr>@if($type === 'post')<th scope="col">Select</th>@endif<th scope="col">Title</th><th scope="col">Address</th><th scope="col">Status</th><th scope="col">Updated</th><th scope="col">Images</th></tr></thead>
                <tbody>
                @foreach($entries as $record)
                    <tr>
                        @if($type === 'post')<td><input form="bulk-posts" type="checkbox" name="ids[]" value="{{ $record->id }}" aria-label="Select {{ $record->title }}"></td>@endif
                        <td>@if($record->trashed()){{ $record->title }}@else<a href="{{ route('admin.content.edit', $record) }}">{{ $record->title }}</a>@endif</td>
                        <td>{{ $record->slug === '' ? '/' : '/'.$record->slug.'/' }}</td>
                        <td><span class="pill">{{ $record->trashed() ? 'Trash' : ($record->status === 'published' && $record->published_at?->isFuture() ? 'Scheduled' : ucfirst($record->status)) }}</span></td>
                        <td>{{ $record->updated_at?->format('j M Y') }}</td>
                        <td>@if($record->trashed())<form action="{{ route('admin.content.restore', $record->id) }}" method="post">@csrf @method('PATCH')<button class="ghost" type="submit">Restore</button></form>
                        @else<a href="{{ route('admin.content.media.edit', $record) }}" aria-label="Manage images for {{ $record->title }}">Manage</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @include('admin.pagination', ['results' => $entries])
        @endif
    </section>
@endsection
