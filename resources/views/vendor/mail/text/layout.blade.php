{{-- The plain text version of every email. Unlike in Laravel's own view, the backslashes that escape user text for Markdown are removed. --}}
@use('App\Support\MarkdownText')
{!! strip_tags($header ?? '') !!}

{!! MarkdownText::unescape(strip_tags($slot)) !!}
@isset($subcopy)

{!! strip_tags($subcopy) !!}
@endisset

{!! strip_tags($footer ?? '') !!}
