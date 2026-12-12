@props(['level'])
@php /** @var \App\Enums\EvidenceLevel $level */ @endphp
<span {{ $attributes->class(['evidence-'.$level->value]) }} title="{{ $level->description() }}">{{ $level->label() }}</span>
