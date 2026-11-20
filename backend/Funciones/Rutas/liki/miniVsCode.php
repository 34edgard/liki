
<?php


use Liki\Routing\Ruta;        
use Liki\Tools\CodeEditor;


return function(){
    
    

$editor = new CodeEditor(DIR . '/backend/workspace', DIR . '/backend/plugins');
$editor->registrarRutas('/editor');
};

