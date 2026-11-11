<?php
use Liki\Routing\Ruta;


return  function (){
    
    Ruta::get('/pheditor',function(){
        include 'pheditor.php';
    });
    
    Ruta::post('/pheditor/login',function(){
        include 'pheditor.php';
    },['pheditor_password']);
    
    
    
    Ruta::get('/pheditor/logout',function(){
        include 'pheditor.php';
    },['logout']);
    
    /*
    Ruta::get('/pheditor/path',function(){
        include 'pheditor.php';
    },['path']);
    
    Ruta::post('/pheditor/action',function(){
        include 'pheditor.php';
    },['token','file']);
    
    Ruta::post('/pheditor/action',function(){
        include 'pheditor.php';
    },['token','file','data']);
    
    Ruta::post('/pheditor/action',function(){
        include 'pheditor.php';
    },['token','name','path','data']);
    Ruta::post('/pheditor/action',function(){
        include 'pheditor.php';
    },['token','file','path']);
    
    
    
    */
};
