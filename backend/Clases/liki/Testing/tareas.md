

Advertencias:

- `TestRuta` depende de estado estático (`Ruta::$routes` se acumula entre tests) y de `$_SERVER`; los tests están ordenados para no interferirse, pero si ejecutas `dispatch()` en otro lado puede cambiar el conteo.
- En `ManejadorBase::csrf()` hay un typo (`halder`) que lanzaría `Error` si se ejecuta; no lo cubrí. Tampoco `modelo()` porque instancia `FlowDB`, que probablemente requiere conexión a BD.
- `Modelo::validarValores()` usa `$this->campos[$campo] == ''` sin verificar existencia; pasar un campo inexistente en `$camposValidar` genera un warning, no una excepción limpia.