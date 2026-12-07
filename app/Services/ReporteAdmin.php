<?php

namespace App\Services;

use App\Models\Orden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReporteAdmin
{
    public function consulta(Request $request): Builder
    {
        $filtros = $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d'.($request->filled('desde') ? '|after_or_equal:desde' : ''),
        ]);

        return Orden::query()
            ->when($filtros['desde'] ?? null, fn ($q, $desde) => $q->whereDate('created_at', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn ($q, $hasta) => $q->whereDate('created_at', '<=', $hasta));
    }

    public function resumen(Builder $pedidos): array
    {
        $aprobados = (clone $pedidos)->where('estado_pago', 'aprobado');

        return [
            'pedidos' => $pedidos->count(),
            'aprobados' => $aprobados->count(),
            'importe' => (int) $aprobados->sum('total'),
            'por_mes' => (clone $aprobados)->selectRaw('substr(created_at, 1, 7) as mes, sum(total) as importe')
                ->groupByRaw('substr(created_at, 1, 7)')->orderBy('mes')->get(),
            'productos' => DB::table('orden_items')->whereIn('orden_id', (clone $aprobados)->select('id'))
                ->selectRaw('producto_id, min(nombre) as nombre, sum(cantidad) as cantidad')
                ->groupBy('producto_id')->groupByRaw('CASE WHEN producto_id IS NULL THEN nombre ELSE NULL END')
                ->orderByDesc('cantidad')->limit(10)->get(),
            'metodos' => (clone $aprobados)->selectRaw('metodo_pago, count(*) as cantidad')
                ->groupBy('metodo_pago')->orderByDesc('cantidad')->get(),
        ];
    }

    public function csv(Builder $pedidos): string
    {
        $archivo = fopen('php://temp', 'w+');
        try {
            fwrite($archivo, "\xEF\xBB\xBF");
            fputcsv($archivo, ['ID', 'Fecha pedido', 'Metodo de pago', 'Estado pago', 'Total COP'], ';', '"', '');
            $seguro = fn (string $valor) => preg_match('/^[\s]*[=+@-]/u', $valor) ? "'".$valor : $valor;
            foreach ($pedidos->latest('id')->cursor() as $orden) {
                fputcsv($archivo, [$orden->id, $orden->created_at?->format('Y-m-d') ?? '',
                    $seguro((string) $orden->metodo_pago), $seguro((string) $orden->estado_pago), (int) $orden->total], ';', '"', '');
            }
            rewind($archivo);
            return stream_get_contents($archivo);
        } finally {
            fclose($archivo);
        }
    }
}
