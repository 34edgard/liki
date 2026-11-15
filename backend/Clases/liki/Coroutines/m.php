<?php


class f{
    public $taskIdCounter =0 ;
    public function h(){
 $taskId = ++$this->taskIdCounter;
        echo $taskId."\n";
    }

    
}


$v = new f();
$v->h();

$v->h();

$v->h();

$v->h();