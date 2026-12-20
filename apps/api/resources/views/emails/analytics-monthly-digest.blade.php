Your Metricove monthly review for {{ $period }}

@foreach ($sections as $name => $values)
{{ str($name)->headline() }}: {{ $values['current'] }} (previous period: {{ $values['previous'] }})
@endforeach

This email contains aggregate totals from records visible to your account.
