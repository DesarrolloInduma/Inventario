<?php

namespace App\Http\Controllers;

use App\Models\Hardware;
use App\Models\Software_Licenciado;
use App\Models\SoftwareInstalacion;
use App\Models\SoftwareLicencia;
use App\Models\Tipo_Software;
use App\Models\UsuarioInv;
use App\Services\SoftwareLicenciaEstado;
use App\Support\SqlServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SoftwareLicenciadoController extends Controller
{
    public function index(Request $request, SoftwareLicenciaEstado $estados)
    {
        $q = trim((string) $request->query('q'));
        $filtro = (string) $request->query('filtro', '');

        $software = Software_Licenciado::with(['tipoSoftware', 'licencias.instalaciones', 'instalaciones'])
            ->when($q !== '', function ($query) use ($q) {
                $query->whereTextLike('Software_Nombre', "%{$q}%")
                    ->orWhereTextLike('Software_Version', "%{$q}%");
            })
            ->orderBy('Software_Id')
            ->get();

        if ($filtro !== '') {
            $software = $software->filter(function (Software_Licenciado $item) use ($filtro, $estados) {
                return match ($filtro) {
                    'vigente' => $item->licencias->contains(fn (SoftwareLicencia $l) => $estados->estado($l) === 'vigente'),
                    'por_vencer' => $item->licencias->contains(fn (SoftwareLicencia $l) => $estados->estado($l) === 'por_vencer'),
                    'vencida' => $item->licencias->contains(fn (SoftwareLicencia $l) => $estados->estado($l) === 'vencida'),
                    'exceso' => $item->licencias->contains(fn (SoftwareLicencia $l) => $l->enExceso()),
                    'sin_asignar' => $item->licencias->contains(fn (SoftwareLicencia $l) => $l->sinInstalaciones()),
                    default => true,
                };
            })->values();
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 15;
        $slice = $software->slice(($page - 1) * $perPage, $perPage)->values();
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $slice,
            $software->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('software.licenciado.index', [
            'software' => $paginator,
            'q' => $q,
            'filtro' => $filtro,
            'estados' => $estados,
        ]);
    }

    public function create()
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        return view('software.licenciado.create', [
            'software' => new Software_Licenciado(),
            'tipos' => Tipo_Software::orderBy('Soft_Tipo_Nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $data = $this->validatedProducto($request);
        // Ya no se guarda clave en el producto; va en software_licencias.
        unset($data['Software_Clave']);
        Software_Licenciado::create($data);

        return redirect()->route('softlic.index')->with('ok', 'Software licenciado creado. Agregue una licencia en el detalle.');
    }

    public function show(string $id, SoftwareLicenciaEstado $estados)
    {
        $software = Software_Licenciado::with([
            'tipoSoftware',
            'licencias.instalaciones.hardware.usuarioInv',
            'instalaciones.hardware.usuarioInv',
            'instalaciones.licencia',
            'instalaciones.usuarioInv',
        ])->findOrFail($id);

        return view('software.licenciado.show', [
            'software' => $software,
            'estados' => $estados,
            'equipos' => Hardware::orderBy('Hw_Serial')->limit(500)->get(),
            'usuarios' => UsuarioInv::orderBy('UsuarioInvNombre')->limit(500)->get(),
            'claveReveladaId' => session('clave_revelada_id'),
            'claveReveladaValor' => session('clave_revelada_valor'),
        ]);
    }

    public function edit(string $id)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        return view('software.licenciado.create', [
            'software' => Software_Licenciado::findOrFail($id),
            'tipos' => Tipo_Software::orderBy('Soft_Tipo_Nombre')->get(),
        ]);
    }

    public function update(Request $request, string $id)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($id);
        $data = $this->validatedProducto($request, $id);
        unset($data['Software_Clave']);
        $software->update($data);

        return redirect()->route('softlic.show', $id)->with('ok', 'Software actualizado.');
    }

    public function destroy(string $id)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::with(['licencias.instalaciones'])
            ->withCount(['licencias', 'instalaciones'])
            ->findOrFail($id);
        if ($software->instalaciones_count > 0) {
            return back()->withErrors(['software' => 'No se puede eliminar: hay instalaciones asociadas.']);
        }

        foreach ($software->licencias as $licencia) {
            if ($licencia->instalaciones->isNotEmpty()) {
                return back()->withErrors(['software' => 'No se puede eliminar: hay licencias con instalaciones.']);
            }
        }

        Software_Licenciado::whereKey($id)->delete();

        return redirect()->route('softlic.index')->with('ok', 'Software eliminado.');
    }

    /** Compat: asignar vía Hard_Soft + instalación con licencia vigente/perpetua preferida. */
    public function asignar(Request $request, string $id)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $data = $request->validate([
            'Hw_Serial' => ['required', 'string', 'exists:Hardware,Hw_Serial'],
            'licencia_id' => ['nullable', 'integer', 'exists:software_licencias,id'],
        ]);

        $software = Software_Licenciado::findOrFail($id);
        $licencia = null;
        if (! empty($data['licencia_id'])) {
            $licencia = SoftwareLicencia::query()
                ->where('software_id', $software->Software_Id)
                ->findOrFail($data['licencia_id']);
        } else {
            $licencia = $software->licencias()->orderByDesc('id')->first();
        }

        if ($licencia && $licencia->puestos_autorizados !== null
            && $licencia->instalaciones()->count() >= (int) $licencia->puestos_autorizados) {
            return back()->withErrors(['Hw_Serial' => 'Se alcanzó el límite de puestos de la licencia.']);
        }

        DB::transaction(function () use ($software, $data, $licencia) {
            $software->hardwares()->syncWithoutDetaching([$data['Hw_Serial']]);
            SoftwareInstalacion::create([
                'software_id' => $software->Software_Id,
                'licencia_id' => $licencia?->id,
                'Hw_Serial' => $data['Hw_Serial'],
                'UsuarioInvID' => Hardware::query()->whereKey($data['Hw_Serial'])->value('UsuarioInvID'),
                'notas' => 'Asignación desde ficha de software.',
            ]);
        });

        return redirect()->route('softlic.show', $id)->with('ok', "Instalación registrada en {$data['Hw_Serial']}.");
    }

    public function liberar(string $id, string $serial)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($id);
        $software->hardwares()->detach($serial);
        SoftwareInstalacion::query()
            ->where('software_id', $software->Software_Id)
            ->where('Hw_Serial', $serial)
            ->delete();

        return redirect()->route('softlic.show', $id)->with('ok', "Instalación liberada de {$serial}.");
    }

    private function validatedProducto(Request $request, ?string $ignoreId = null): array
    {
        return $request->validate([
            'Soft_Tipo_Id' => ['required', 'integer', 'exists:Tipo_Software,Soft_Tipo_Id'],
            'Software_Nombre' => ['required', 'string', 'max:100', SqlServer::uniqueRule('Software_Licenciado', 'Software_Nombre', $ignoreId, 'Software_Id')],
            'Software_Cantidad' => ['nullable', 'integer', 'min:0'],
            'Software_Version' => ['nullable', 'string', 'max:50'],
            'Software_Tip_Licenciamiento' => ['nullable', 'string', 'max:50'],
        ]);
    }
}
