<x-mail::message>
# Centro de alertas · Inventario INDUMA

{{ $resumen['total'] ?? 0 }} alerta(s): {{ $resumen['criticas'] ?? 0 }} crítica(s), {{ $resumen['avisos'] ?? 0 }} aviso(s).

@php($items = collect($resumen['items'] ?? [])->take(40))

@if($items->isEmpty())
No hay ítems nuevos para notificar.
@else
| Severidad | Serial | Detalle |
|:--|:--|:--|
@foreach($items as $item)
| {{ ($item['severidad'] ?? '') === 'critica' ? 'Crítica' : 'Aviso' }} | `{{ $item['serial'] ?? '' }}` | **{{ $item['titulo'] ?? '' }}** — {{ $item['detalle'] ?? '' }} |
@endforeach
@endif

Revise el centro de alertas en la aplicación para el listado completo.

{{-- Sin precios ni fechas de ingreso/entrega de inventario. --}}
</x-mail::message>
