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
    }
    
    ];
