<?php

return [

    /*
    | Contraseña especial para el borrado permanente masivo de equipos.
    | Vacía = borrado masivo deshabilitado.
    */
    'bulk_delete_password' => (string) env('HARDWARE_BULK_DELETE_PASSWORD', ''),

    'bulk_delete_max_attempts' => 5,

    'bulk_delete_lock_minutes' => 15,

];
