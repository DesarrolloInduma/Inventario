<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ventanas de proximidad (días)
    |--------------------------------------------------------------------------
    | critical_days: ventana inmediata / crítica (umbral 15 por defecto)
    | warn_days: ventana de aviso (incluye la crítica; umbral 30 por defecto)
    */
    'critical_days' => (int) env('ALERT_CRITICAL_DAYS', 15),
    'warn_days' => (int) env('ALERT_WARN_DAYS', 30),

    /*
    | Ciclo esperado entre mantenimientos (días).
    | Próximo vencimiento = última fecha de mantenimiento + ciclo.
    | Sin historial: se usa Hw_FechaIngresoInventario o Hw_FechaEntrega si existen.
    */
    'mantenimiento_ciclo_dias' => (int) env('ALERT_MANT_CICLO_DIAS', 180),

    /*
    | Correo de alertas.
    | null = auto (solo si el mailer no es log/array)
    | true/false = forzar
    */
    'email_enabled' => filter_var(
        env('ALERT_EMAIL_ENABLED', ''),
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    ),

    /*
    | Destinatarios (@induma.com.co), separados por coma.
    | Default: practicante.infra@induma.com.co
    */
    'email_recipients' => env(
        'ALERT_EMAIL_RECIPIENTS',
        'practicante.infra@induma.com.co'
    ),

    /*
    | Hora local (America/Bogota) del schedule diario HH (0-23).
    */
    'schedule_hour' => max(0, min(23, (int) env('ALERT_SCHEDULE_HOUR', 7))),

    /*
    | Reintentos máximos por clave dedupe cuando el estado es fallido.
    */
    'max_retries' => max(1, (int) env('ALERT_EMAIL_MAX_RETRIES', 3)),

    /*
    | Horas sin una ejecución exitosa de alertas:notificar antes de avisar
    | al administrador en /alertas.
    */
    'scheduler_stale_hours' => max(1, (int) env('ALERT_SCHEDULER_STALE_HOURS', 25)),

];
