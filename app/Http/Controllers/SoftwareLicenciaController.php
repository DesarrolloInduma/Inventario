<?php

namespace App\Http\Controllers;

use App\Models\Hardware;
use App\Models\Software_Licenciado;
use App\Models\SoftwareInstalacion;
use App\Models\SoftwareLicencia;
use App\Models\UsuarioInv;
use App\Services\HardwareBitacora;
use App\Services\SoftwareLicenciaEstado;
use App\Support\ActaUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SoftwareLicenciaController extends Controller
{
    public function store(Request $request, string $softwareId)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($softwareId);
        $data = $this->validatedLicencia($request);
        $this->assertFechas($data);

        $licencia = new SoftwareLicencia($data);
        $licencia->software_id = $software->Software_Id;
        $licencia->save();
        $this->guardarDocumento($request, $licencia);
        $licencia->save();

        app(HardwareBitacora::class)->registrarEvento(
            $this->hardwarePlaceholder($software),
            "creación licencia software #{$software->Software_Id} licencia #{$licencia->id}",
            $request->user()
        );

        return redirect()
            ->route('softlic.show', $software->Software_Id)
            ->with('ok', "Licencia #{$licencia->id} creada (historial de renovaciones conservado).");
    }

    public function update(Request $request, string $softwareId, int $licenciaId)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($softwareId);
        $licencia = SoftwareLicencia::query()
            ->where('software_id', $software->Software_Id)
            ->findOrFail($licenciaId);

        $data = $this->validatedLicencia($request, actualizarClave: $request->filled('clave'));
        $this->assertFechas($data);

        if (! $request->filled('clave')) {
            unset($data['clave']);
        }

        $licencia->fill($data);
        $this->guardarDocumento($request, $licencia);
        $licencia->save();

        app(HardwareBitacora::class)->registrarEvento(
            $this->hardwarePlaceholder($software),
            "edición licencia software #{$software->Software_Id} licencia #{$licencia->id}",
            $request->user()
        );

        return redirect()
            ->route('softlic.show', $software->Software_Id)
            ->with('ok', "Licencia #{$licencia->id} actualizada.");
    }

    public function destroy(Request $request, string $softwareId, int $licenciaId)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($softwareId);
        $licencia = SoftwareLicencia::query()
            ->where('software_id', $software->Software_Id)
            ->withCount('instalaciones')
            ->findOrFail($licenciaId);

        if ($licencia->instalaciones_count > 0) {
            return back()->withErrors([
                'licencia' => 'No se puede eliminar: la licencia tiene instalaciones asociadas.',
            ]);
        }

        if ($licencia->documento_path) {
            Storage::disk('local')->delete($licencia->documento_path);
        }

        $id = $licencia->id;
        $licencia->delete();

        app(HardwareBitacora::class)->registrarEvento(
            $this->hardwarePlaceholder($software),
            "eliminación licencia software #{$software->Software_Id} licencia #{$id}",
            $request->user()
        );

        return redirect()
            ->route('softlic.show', $software->Software_Id)
            ->with('ok', "Licencia #{$id} eliminada.");
    }

    public function revelarClave(Request $request, string $softwareId, int $licenciaId)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($softwareId);
        $licencia = SoftwareLicencia::query()
            ->where('software_id', $software->Software_Id)
            ->findOrFail($licenciaId);

        app(HardwareBitacora::class)->registrarEvento(
            $this->hardwarePlaceholder($software),
            "mostrar clave licencia software #{$software->Software_Id} licencia #{$licencia->id}",
            $request->user()
        );

        return redirect()
            ->route('softlic.show', $software->Software_Id)
            ->with('clave_revelada_id', $licencia->id)
            ->with('clave_revelada_valor', $licencia->clave);
    }

    public function descargarDocumento(string $softwareId, int $licenciaId): StreamedResponse
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $licencia = SoftwareLicencia::query()
            ->where('software_id', $softwareId)
            ->findOrFail($licenciaId);

        abort_unless($licencia->documento_path && Storage::disk('local')->exists($licencia->documento_path), 404);

        return Storage::disk('local')->download(
            $licencia->documento_path,
            $licencia->documento_nombre ?: basename($licencia->documento_path)
        );
    }

    public function storeInstalacion(Request $request, string $softwareId)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($softwareId);
        $data = $request->validate([
            'licencia_id' => ['nullable', 'integer', 'exists:software_licencias,id'],
            'Hw_Serial' => ['nullable', 'string', 'exists:Hardware,Hw_Serial'],
            'UsuarioInvID' => ['nullable', 'string', 'exists:UsuarioInv,UsuarioInvID'],
            'notas' => ['nullable', 'string', 'max:300'],
        ]);

        if (! empty($data['licencia_id'])) {
            $lic = SoftwareLicencia::query()
                ->where('software_id', $software->Software_Id)
                ->findOrFail($data['licencia_id']);
            $data['licencia_id'] = $lic->id;
        }

        $inst = SoftwareInstalacion::create([
            'software_id' => $software->Software_Id,
            'licencia_id' => $data['licencia_id'] ?? null,
            'Hw_Serial' => $data['Hw_Serial'] ?? null,
            'UsuarioInvID' => $data['UsuarioInvID'] ?? null,
            'notas' => $data['notas'] ?? null,
        ]);

        app(HardwareBitacora::class)->registrarEvento(
            $this->hardwarePlaceholder($software),
            "creación instalación #{$inst->id} software #{$software->Software_Id}",
            $request->user()
        );

        return redirect()
            ->route('softlic.show', $software->Software_Id)
            ->with('ok', 'Instalación registrada.');
    }

    public function destroyInstalacion(Request $request, string $softwareId, int $instalacionId)
    {
        abort_unless(auth()->user()?->esAdmin(), 403);

        $software = Software_Licenciado::findOrFail($softwareId);
        $inst = SoftwareInstalacion::query()
            ->where('software_id', $software->Software_Id)
            ->findOrFail($instalacionId);

        $id = $inst->id;
        $inst->delete();

        app(HardwareBitacora::class)->registrarEvento(
            $this->hardwarePlaceholder($software),
            "eliminación instalación #{$id} software #{$software->Software_Id}",
            $request->user()
        );

        return redirect()
            ->route('softlic.show', $software->Software_Id)
            ->with('ok', 'Instalación eliminada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedLicencia(Request $request, bool $actualizarClave = true): array
    {
        $rules = [
            'version' => ['nullable', 'string', 'max:50'],
            'tipo_licencia' => ['nullable', 'string', 'max:50'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_vencimiento' => ['nullable', 'date'],
            'puestos_autorizados' => ['nullable', 'integer', 'min:0'],
            'proveedor' => ['nullable', 'string', 'max:120'],
            'observaciones' => ['nullable', 'string', 'max:300'],
            'documento' => ActaUpload::rules(required: false),
        ];

        if ($actualizarClave) {
            $rules['clave'] = ['nullable', 'string', 'max:500'];
        }

        return $request->validate($rules, ActaUpload::messages('documento'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertFechas(array $data): void
    {
        if (! empty($data['fecha_inicio']) && ! empty($data['fecha_vencimiento'])) {
            if ($data['fecha_vencimiento'] < $data['fecha_inicio']) {
                throw ValidationException::withMessages([
                    'fecha_vencimiento' => 'La fecha de vencimiento debe ser posterior a la de inicio.',
                ]);
            }
        }
    }

    private function guardarDocumento(Request $request, SoftwareLicencia $licencia): void
    {
        if (! $request->hasFile('documento')) {
            return;
        }

        $file = $request->file('documento');
        if ($licencia->documento_path) {
            Storage::disk('local')->delete($licencia->documento_path);
        }

        $dir = 'licencias/'.($licencia->id ?: 'tmp');
        $path = $file->store($dir, 'local');
        $licencia->documento_path = $path;
        $licencia->documento_nombre = $file->getClientOriginalName();
        $licencia->documento_mime = $file->getClientMimeType();
        $licencia->documento_tamanio = $file->getSize();
    }

    private function hardwarePlaceholder(Software_Licenciado $software): Hardware
    {
        // Bitácora exige un Hardware; usamos un stub no persistido si no hay equipo.
        $hw = new Hardware([
            'Hw_Serial' => 'SOFT-'.$software->Software_Id,
            'Hw_Nombre' => $software->Software_Nombre ?: ('Software #'.$software->Software_Id),
        ]);
        $hw->exists = false;

        return $hw;
    }
}
