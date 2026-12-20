@if($visible('author') && $post->author_ids)
    <span>{{ \App\Models\User::whereIn('id', $post->author_ids)->orderBy('name')->pluck('name')->implode(', ') }}</span>
@endif
@if($visible('reading'))
    <span>{{ max(1, (int) ceil(str_word_count(strip_tags($post->body ?? '')) / 220)) }} min read</span>
@endif
