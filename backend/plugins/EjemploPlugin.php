




<?php
class EditorPlugin_EjemploPlugin
{
    public function meta(): array
    {
        return [
            'name'        => 'Ejemplo',
            'version'     => '1.0',
            'description' => 'Plugin de ejemplo: añade un botón y loguea guardados',
        ];
    }

    // Hooks que este plugin implementa
    public function hooks(): array
    {
        return ['before_save', 'after_save', 'on_open'];
    }

    public function before_save(array $data): array
    {
        // Puede devolver ['cancel' => true] para abortar
        return [];
    }

    public function after_save(array $data): array
    {
        error_log('[Plugin Ejemplo] Guardado: ' . $data['path']);
        return [];
    }

    public function on_open(array $data): array
    {
        return [];
    }

    // HTML que se inyecta en la toolbar
    public function toolbar(): string
    {
        return '<button class="btn btn-sm btn-outline-info" onclick="alert(\'Plugin Ejemplo activo\')">'
             . '<i class="bi bi-puzzle"></i> Ejemplo</button>';
    }
}
