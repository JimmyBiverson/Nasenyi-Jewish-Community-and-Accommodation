@extends('admin.layout')
@section('title', 'Blog display')
@section('main')
    @include('admin.banner', ['heading' => 'Blog Display', 'description' => 'Set post visibility and design the listings for each section.'])
    <form class="panel admin-blog-display" method="post" action="{{ route('admin.blog-display.update') }}">
        @csrf @method('PATCH')
        <h2>Global post visibility</h2>
        <p class="subtle">Publication date and last updated date are independent. To hide both, clear both boxes. Section and post overrides show when set to Show or Hide.</p>
        <div class="form-grid">
            @foreach($fields as $key => $label)
                <label><input type="hidden" name="global[{{ $key }}]" value="0"><input type="checkbox" name="global[{{ $key }}]" value="1" @checked(old('global.'.$key, $global[$key]))> {{ $label }}</label>
            @endforeach
        </div>
        @foreach($blocks as $name => $options)
            <fieldset data-posts-config>
                <legend>{{ $name === 'home' ? 'Homepage updates' : 'Updates and archives' }}</legend>
                <div class="form-grid">
                    @foreach(['custom' => 'Use custom design', 'pagination' => 'Numbered pagination', 'load_more' => 'Load more', 'loop' => 'Loop carousel', 'shadow' => 'Card shadow', 'border' => 'Card border', 'reveal' => 'Entrance animation'] as $key => $label)
                        <label><input type="hidden" name="{{ $name }}[{{ $key }}]" value="0"><input type="checkbox" name="{{ $name }}[{{ $key }}]" value="1" @checked(old($name.'.'.$key, $options[$key] ?? ($key === 'reveal')))> {{ $label }}</label>
                    @endforeach
                    @foreach(['layout' => \App\Support\BlogDisplay::LAYOUTS, 'order' => ['newest','oldest'], 'ratio' => ['auto','1/1','4/3','3/2','16/9'], 'position'=>['inherit','center','top','bottom'], 'fit' => ['cover','contain'], 'hover' => ['none','lift','zoom'], 'font' => ['inherit','serif','sans-serif']] as $key => $choices)
                        <label class="field">{{ ucfirst($key) }}<select data-option="{{ $key }}" name="{{ $name }}[{{ $key }}]">
                            @foreach($choices as $choice)
                                <option @selected(old($name.'.'.$key, $options[$key] ?? $choices[0]) === $choice)>{{ $choice }}</option>
                            @endforeach
                        </select></label>
                    @endforeach
                    @foreach(['count' => 'Posts per page', 'desktop' => 'Desktop columns', 'tablet' => 'Tablet columns', 'mobile' => 'Mobile columns', 'gap' => 'Spacing in pixels', 'radius' => 'Corner radius in pixels', 'excerpt_length' => 'Excerpt length', 'autoplay' => 'Carousel interval in milliseconds (0 disables)'] as $key => $label)
                        <label class="field">{{ $label }}<input type="number" data-option="{{ $key }}" name="{{ $name }}[{{ $key }}]" value="{{ old($name.'.'.$key, $options[$key] ?? 0) }}"></label>
                    @endforeach
                    @foreach(['category' => 'Category', 'tag' => 'Tag', 'ids' => 'Manual post IDs in display order', 'more_text' => 'Read link label', 'background' => 'Card colour (#RRGGBB)', 'text' => 'Text colour (#RRGGBB)'] as $key => $label)
                        <label class="field">{{ $label }}<input data-option="{{ $key }}" name="{{ $name }}[{{ $key }}]" value="{{ old($name.'.'.$key, $key === 'ids' ? implode(', ', $options['ids']) : ($options[$key] ?? '')) }}"></label>
                    @endforeach
                    @foreach(\Illuminate\Support\Arr::except($fields, ['related']) as $key => $label)
                        <label class="field">{{ $label }}<select name="{{ $name }}[metadata][{{ $key }}]">
                            @foreach(['inherit','show','hide'] as $choice)
                                <option value="{{ $choice }}" @selected(old($name.'.metadata.'.$key,$options['metadata'][$key] ?? 'inherit') === $choice)>{{ ucfirst($choice) }}</option>
                            @endforeach
                        </select></label>
                    @endforeach
                </div>
                <details><summary>Published post IDs</summary><ul>@foreach($titles as $id => $title)<li>{{ $id }} · {{ $title }}</li>@endforeach</ul></details>
                <div data-posts-preview class="panel"><strong>{{ $titles->first() ?? 'Post card preview' }}</strong><p data-preview-label>Read story</p></div>
            </fieldset>
        @endforeach
        <button type="submit">Save display settings</button>
    </form>
    <section class="panel">
        <h2>Reusable content blocks</h2>
        <form method="post" action="{{ route('admin.blog-display.blocks') }}" class="form-grid">
            @csrf
            <label class="field">Block name<input name="name" required maxlength="80" list="reusable-block-names" value="{{ old('name') }}"></label>
            <datalist id="reusable-block-names">@foreach(array_keys($reusableBlocks) as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
            <label class="field full">Block HTML<textarea name="html" rows="4" maxlength="15000">{{ old('html') }}</textarea></label>
            <div class="actions"><button type="submit" name="action" value="save">Save or replace block</button>
                <button type="submit" name="action" value="remove" class="ghost">Remove named block</button></div>
        </form>
        @if($reusableBlocks)
            <ul>@foreach($reusableBlocks as $name => $html)<li><details><summary>{{ $name }}</summary><pre><code>{{ $html }}</code></pre></details></li>@endforeach</ul>
        @endif
    </section>
@endsection
