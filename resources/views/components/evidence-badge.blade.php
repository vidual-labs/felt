@props(['level', 'quiet' => false])
@php /** @var \App\Enums\EvidenceLevel $level */ @endphp
@if ($quiet && $level === \App\Enums\EvidenceLevel::Sourced)
    <span {{ $attributes->class(['evidence-sourced-quiet']) }} title="{{ $level->description() }}"><span aria-hidden="true">●</span> {{ $level->label() }}</span>
@else
    <span {{ $attributes->class(['evidence-'.$level->value]) }} title="{{ $level->description() }}">{{ $level->label() }}</span>
@endif
