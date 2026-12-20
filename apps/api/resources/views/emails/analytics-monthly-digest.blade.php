Your Metricove monthly review for {{ $period }}

@foreach ($sections as $name => $values)
{{ str($name)->headline() }}:
@if (isset($values['breakdown']))
Readings: {{ $values['readings']['current'] }} (previous period: {{ $values['readings']['previous'] }})
@foreach ($values['breakdown'] as $row)
{{ $row['label'] }}: {{ $row['current'] }} (previous period: {{ $row['previous'] }}; change: {{ $row['delta'] }}; percent: {{ $row['percent_delta'] === null ? 'not available' : $row['percent_delta'].'%' }})
@endforeach
@elseif (isset($values['distance_breakdown']))
Distance by unit:
@foreach ($values['distance_breakdown'] as $row)
{{ $row['label'] }}: {{ $row['current'] }} (previous period: {{ $row['previous'] }}; change: {{ $row['delta'] }}; percent: {{ $row['percent_delta'] === null ? 'not available' : $row['percent_delta'].'%' }})
@endforeach
Costs by currency:
@foreach ($values['cost_breakdown'] as $row)
{{ $row['label'] }}: {{ $row['current'] }} (previous period: {{ $row['previous'] }}; change: {{ $row['delta'] }}; percent: {{ $row['percent_delta'] === null ? 'not available' : $row['percent_delta'].'%' }})
@endforeach
@else
{{ $values['current'] }} (previous period: {{ $values['previous'] }}; change: {{ $values['delta'] }}; percent: {{ $values['percent_delta'] === null ? 'not available' : $values['percent_delta'].'%' }})
@endif
@endforeach

This email contains aggregate totals from records visible to your account.
