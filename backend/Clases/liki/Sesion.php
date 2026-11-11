<?php
namespace Liki;


class Sesion {
  public static function init() {
    if (session_status() === PHP_SESSION_NONE) {
      session_start();
    }
  }

  // Configura los parámetros de la cookie de sesión
  public static function setCookieParams(array $options) {
    if (session_status() === PHP_SESSION_NONE) {
      session_set_cookie_params($options);
    }
  }

  // Establece (o devuelve) el nombre de la sesión
  public static function name(?string $name = null): string {
    if ($name !== null && session_status() === PHP_SESSION_NONE) {
      return session_name($name);
    }
    return session_name();
  }

  public static function get(string $name, $defaul=null){
      self::init();
     if(!isset($_SESSION[$name]))
         $_SESSION[$name] = $defaul;
    return $_SESSION[$name];
  }

  public static function set(string $name, $defaul =null){
      self::init();
     $_SESSION[$name] = $defaul;
  }
}