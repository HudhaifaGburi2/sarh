@php
    $values = \App\Quotes\QuoteMessage::values($quote, app()->getLocale());
    $rows = [
        'product' => $values['product'],
        'standard' => $values['standard'],
        'quantity' => $values['quantity'],
        'packing' => $values['packing'],
        'incoterm' => $values['incoterm'],
        'destination' => $values['destination'],
        'delivery_window' => $values['delivery_window'],
        'payment' => $values['payment'],
        'name' => $values['name'],
        'company' => $values['company'],
        'country' => $values['country'],
        'phone' => $values['phone'],
        'email' => (string) $quote->email,
        'language' => __('quote.mail.languages.'.$quote->locale),
    ];
@endphp
<x-mail::message>
<div dir="{{ \App\Support\Locales::dir(app()->getLocale()) }}" style="text-align: start;">

# {{ __('quote.mail.title') }}

**{{ $quote->reference }}** · {{ $quote->created_at?->setTimezone(config('sarh.display_timezone'))->format('Y-m-d H:i') }}

<x-mail::table>
| | |
|:--|:--|
@foreach ($rows as $key => $value)
@if (filled($value))
| {{ __('quote.mail.fields.'.$key) }} | {{ $value }} |
@endif
@endforeach
</x-mail::table>

@if (filled($quote->notes))
**{{ __('quote.mail.fields.notes') }}**

{{ $quote->notes }}
@endif

<x-mail::button :url="$adminUrl">
{{ __('quote.admin.open') }}
</x-mail::button>

@if (filled($values['product_url']))
{{ __('quote.mail.fields.product_url') }}: {{ $values['product_url'] }}
@endif

</div>
</x-mail::message>
