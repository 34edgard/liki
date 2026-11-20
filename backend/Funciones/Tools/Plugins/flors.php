<?php

use Liki\Consola\Flors;









 

return [
    'instalar'=>[Flors::class,'instalar'],
    'desplegar'=>[Flors::class,'desplegar'],
    'remover'=> [Flors::class,'remover'],
    'rollback'=>[Flors::class,'rollback'],
    'listar'=> function () {
        foreach (self::cargarFlors()['instalados'] as $p) 
            echo "  {$p['nombre']} v{$p['version']} ({$p['instalado_en']})\n";
        
    },
    'snapshots'=>function(){
        foreach (self::listarSnapshots() as $s) 
            echo "  {$s['id']}  {$s['paquete']} v{$s['version']}  {$s['fecha']}\n";
    },
    'crear'=>[Flors::class,'crearPaquete'],
    'validar'=>[Flors::class,'validar'],
    
    'ayuda'=>function(){
        echo 'HELP
        Flors - Gestor de Paquetes
        
        Uso: php Flors.php <comando> [args]
        
        Comandos:
          instalar <struct>           Instala un paquete desde ZIP
          desplegar <struct>          Instala + ejecuta scripts + testing
          remover <nombre>            Remueve un paquete instalado
          rollback <nombre>           Revierte al último snapshot
          listar                      Lista paquetes instalados
          snapshots                   Lista snapshots disponibles
          crear <nombre> <dir>        Crea paquete ZIP desde carpeta
          validar <struct>            Valida un paquete
        
        Opciones:
          --sin-testing               Salta el testing en desplegar
        HELP';
    },
     'proveedores'=>function(){
    foreach (self::listarProveedores() as $nombre => $url) 
        echo "  $nombre  →  $url\n";
    },
    
     'indice'=> function(){
    $prov = $args[0] ?? null;
    if (!$prov) { self::error("Falta proveedor"); exit(1); }
    $idx = self::obtenerIndice($prov, 0);
    if (!$idx) exit(1);
    echo "Proveedor: {$idx['proveedor']}  (generado: {$idx['generado']})\n";
    foreach ($idx['paquetes'] as $p) {
        echo sprintf("  %-20s %-10s %s\n", $p['nombre'], $p['version'], $p['descripcion'] ?? '');
    }
     },
     'buscar'=>function(){
    $paq = $args[0] ?? null;
    if (!$paq) { self::error("Falta paquete"); exit(1); }
    $res = self::buscarEnProveedores($paq);
    if (!$res) { echo "No encontrado en ningún proveedor.\n";  }
    foreach ($res as $prov => $info) {
        echo "[$prov] {$info['nombre']} v{$info['version']}\n";
        if (!empty($info['versiones_disponibles'])) {
            echo "  Versiones: " . implode(', ', $info['versiones_disponibles']) . "\n";
        }
    }
     },
    
    'descargar'=>function(){
   // php Flors.php descargar <paquete> <proveedor> [version] [--forzar]
   $paq  = $args[0] ?? null;
   $prov = $args[1] ?? null;
   $ver  = $args[2] ?? null;
   if (!$paq || !$prov) { self::error("Uso: descargar <paquete> <proveedor> [version]"); exit(1); }
   $ok = self::descargar($paq, $prov, $ver, ['forzar' => in_array('--forzar', $args)]);
   exit($ok ? 0 : 1);
    },
    
     'instalar-remoto'=>function(){
    // php Flors.php instalar-remoto <paquete> <proveedor> [version]
    $paq  = $args[0] ?? null;
    $prov = $args[1] ?? null;
    $ver  = $args[2] ?? null;
    if (!$paq || !$prov) { self::error("Uso: instalar-remoto <paquete> <proveedor> [version]"); exit(1); }
    $ok = self::desplegarDesde($paq, $prov, $ver);
    exit($ok ? 0 : 1);
     }
    ];
