<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ventanas de proximidad (días)
    |--------------------------------------------------------------------------
    | critical_days: ventana inmediata / crítica
    | warn_days: ventana de aviso (incluye la crítica)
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
    | Correo a admins @induma.com.
    | null = auto (solo si el mailer no es log/array)
    | true/false = forzar
    */
    'email_enabled' => filter_var(
        env('ALERT_EMAIL_ENABLED', ''),
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    ),

];
