<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Límite máximo de filas de detalle en PDF
    |--------------------------------------------------------------------------
    */
    'max_rows' => (int) env('REPORTES_MAX_ROWS', 3000),

    /*
    |--------------------------------------------------------------------------
    | Catálogo de reportes PDF
    | admin_only: solo administradores
    | paper: portrait|landscape
    |--------------------------------------------------------------------------
    */
    'catalogo' => [
        'inventario' => [
            'titulo' => 'Inventario general',
            'descripcion' => 'Equipos del parque con filtros de sede, ubicación, responsable y estado.',
            'admin_only' => false,
            'paper' => 'landscape',
            'icono' => 'bi-pc-display',
            'filtros' => ['sede', 'ubicacion', 'responsable', 'estado', 'periodo'],
        ],
        'computadores' => [
            'titulo' => 'Computadores',
            'descripcion' => 'Inventario del módulo de computadores.',
            'admin_only' => false,
            'paper' => 'landscape',
            'icono' => 'bi-laptop',
            'filtros' => ['sede', 'ubicacion', 'responsable', 'estado', 'periodo'],
        ],
        'impresoras' => [
            'titulo' => 'Impresoras',
            'descripcion' => 'Inventario del módulo de impresoras.',
            'admin_only' => false,
            'paper' => 'landscape',
            'icono' => 'bi-printer',
            'filtros' => ['sede', 'ubicacion', 'responsable', 'estado', 'periodo'],
        ],
        'camaras' => [
            'titulo' => 'Cámaras',
            'descripcion' => 'Inventario del módulo de cámaras.',
            'admin_only' => false,
            'paper' => 'landscape',
            'icono' => 'bi-camera-video',
            'filtros' => ['sede', 'ubicacion', 'responsable', 'estado', 'periodo'],
        ],
        'software' => [
            'titulo' => 'Software y licencias',
            'descripcion' => 'Productos y licencias sin claves ni documentos.',
            'admin_only' => false,
            'paper' => 'landscape',
            'icono' => 'bi-key',
            'filtros' => ['estado', 'periodo'],
        ],
        'mantenimientos' => [
            'titulo' => 'Mantenimientos',
            'descripcion' => 'Historial y programados. Diagnóstico reservado solo para admin.',
            'admin_only' => false,
            'paper' => 'landscape',
            'icono' => 'bi-tools',
            'filtros' => ['sede', 'ubicacion', 'estado', 'periodo', 'categoria'],
        ],
        'garantias' => [
            'titulo' => 'Garantías',
            'descripcion' => 'Equipos con fin de garantía y estado de vigencia.',
            'admin_only' => false,
            'paper' => 'portrait',
            'icono' => 'bi-shield-check',
            'filtros' => ['sede', 'ubicacion', 'estado', 'periodo'],
        ],
        'movimientos' => [
            'titulo' => 'Movimientos',
            'descripcion' => 'Cambios de usuario, ubicación y reactivaciones.',
            'admin_only' => true,
            'paper' => 'landscape',
            'icono' => 'bi-arrow-left-right',
            'filtros' => ['periodo', 'categoria'],
        ],
        'bajas' => [
            'titulo' => 'Bajas',
            'descripcion' => 'Equipos dados de baja con motivo.',
            'admin_only' => true,
            'paper' => 'portrait',
            'icono' => 'bi-x-octagon',
            'filtros' => ['sede', 'ubicacion', 'periodo'],
        ],
        'resumen' => [
            'titulo' => 'Resumen ejecutivo',
            'descripcion' => '1–2 páginas con totales y distribución. Sin tablas masivas.',
            'admin_only' => false,
            'paper' => 'portrait',
            'icono' => 'bi-bar-chart',
            'filtros' => [],
        ],
        // Arquitectura lista: no expuesto aún.
        'auditoria_fisica' => [
            'titulo' => 'Auditoría física',
            'descripcion' => 'Reservado para implementación futura.',
            'admin_only' => true,
            'paper' => 'portrait',
            'icono' => 'bi-clipboard2-check',
            'filtros' => [],
            'disabled' => true,
        ],
    ],
];
