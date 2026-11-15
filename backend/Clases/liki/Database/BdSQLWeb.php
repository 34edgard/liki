<?php
namespace Liki\Database;

use Liki\Database\FlowDB;
use Liki\Database\ConsultasBD;

class BdSQLWeb
{
    /** Lista blanca de operadores válidos */
    private const OPERADORES = ['=', '!=', '<', '>', '<=', '>=', 'LIKE'];

    /** ------------------------------------------------------------------ */
    /**  HELPERS                                                            */
    /** ------------------------------------------------------------------ */

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** Valida un identificador (tabla/columna) para evitar inyección */
    private static function ident(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Identificador inválido: $name");
        }
        return $name;
    }

    /** Devuelve las tablas de la BD según el driver */
    private static function listarTablas(ConsultasBD $con): array
    {
        $sql = [
            'sqlite' => "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'",
            'mysql'  => 'SHOW TABLES',
        ];
        $res = $con->consultarRegistro($sql[DB_DRIVER], []);
        $tablas = [];
        foreach ($res as $fila) {
            $tablas[] = reset($fila); // primer valor
        }
        return $tablas;
    }

    /** Devuelve las columnas de una tabla */
    private static function columnasTabla(ConsultasBD $con, string $tabla): array
    {
        $tabla = self::ident($tabla);
        if (DB_DRIVER === 'sqlite') {
            $res = $con->consultarRegistro("PRAGMA table_info($tabla)");
            return array_map(fn($c) => $c['name'], $res);
        }
        // mysql
        $res = $con->consultarRegistro("SHOW COLUMNS FROM $tabla");
        return array_map(fn($c) => $c['Field'], $res);
    }

    /** Obtiene la PK de una tabla (asume 'id' o primera columna) */
    private static function primaryKey(ConsultasBD $con, string $tabla): string
    {
        $tabla = self::ident($tabla);
        if (DB_DRIVER === 'sqlite') {
            $res = $con->consultarRegistro("PRAGMA table_info($tabla)");
            foreach ($res as $c) {
                if (!empty($c['pk'])) return $c['name'];
            }
        } else {
            $res = $con->consultarRegistro("SHOW KEYS FROM $tabla WHERE Key_name = 'PRIMARY'");
            if (!empty($res[0]['Column_name'])) return $res[0]['Column_name'];
        }
        return 'id';
    }

    /** ------------------------------------------------------------------ */
    /**  VISTA PRINCIPAL: lista de tablas                                   */
    /** ------------------------------------------------------------------ */

    public static function bdSQLWeb(): void
    {
        $con = new ConsultasBD();
        $tablas = self::listarTablas($con);

        echo '<div class="container-fluid"><div class="row">';

        // Menú lateral
        echo '<nav class="col-md-2 d-none d-md-block bg-light sidebar" style="position:sticky;top:0;height:100vh;overflow:auto">';
        echo '<h5 class="p-2">Tablas</h5><ul class="nav flex-column">';
        foreach ($tablas as $t) {
            echo '<li class="nav-item"><a class="nav-link" href="#tabla_' . self::esc($t) . '">' . self::esc($t) . '</a></li>';
        }
        echo '</ul></nav>';

        echo '<main class="col-md-10">';

        // Formulario de creación de tabla
        echo '<div class="card my-3"><div class="card-header">Crear tabla</div><div class="card-body">
            <form hx-post="/bdSQLWeb/crearTabla" hx-target="#main" hx-swap="innerHTML">
                <div class="form-row">
                    <div class="col"><input class="form-control" name="nombre" placeholder="Nombre tabla" required></div>
                    <div class="col"><input class="form-control" name="columnas" placeholder="id INTEGER PRIMARY KEY, nombre TEXT" required></div>
                    <div class="col"><button class="btn btn-success">Crear</button></div>
                </div>
            </form></div></div>';

        foreach ($tablas as $tabla) {
            self::renderTabla($con, $tabla, 50, 1, '');
        }

        echo '</main></div></div>';
    }

    /** ------------------------------------------------------------------ */
    /**  VISTA: una tabla (con paginación + buscador)                       */
    /** ------------------------------------------------------------------ */

    public static function renderTabla(ConsultasBD $con, string $tabla, int $limit = 50, int $pagina = 1, string $campo = ''): void
    {
        $tabla   = self::ident($tabla);
        $limit   = max(1, min((int)$limit, 500));
        $pagina  = max(1, (int)$pagina);
        $offset  = ($pagina - 1) * $limit;
        $pk      = self::primaryKey($con, $tabla);
        $columnas = self::columnasTabla($con, $tabla);

        // Total de filas
        $total = (int)($con->consultarRegistro("SELECT COUNT(*) AS num FROM $tabla")[0]['num'] ?? 0);

        // WHERE de búsqueda (escapado simple)
        $where  = '';
        $params = [];
        if ($campo !== '') {
            $parts = [];
            foreach ($columnas as $c) {
                $parts[] = "$c LIKE ?";
                $params[] = $campo . '%';
            }
            $where = 'WHERE ' . implode(' OR ', $parts);
        }

        $filas = $con->consultarRegistro(
            "SELECT * FROM $tabla $where LIMIT $limit OFFSET $offset",
            $params
        );

        echo '<section id="tabla_' . self::esc($tabla) . '" class="card my-4">';
        echo '<div class="card-header d-flex justify-content-between">';
        echo '<strong>' . self::esc($tabla) . '</strong>';
        echo '<span>' . $total . ' registros — PK: ' . self::esc($pk) . '</span>';
        echo '</div>';

        // Formulario de búsqueda / límite
        echo '<form class="p-2 d-flex gap-2" hx-get="/bdSQLWeb/tabla" hx-target="#tabla_' . self::esc($tabla) . '" hx-swap="outerHTML">';
        echo '<input type="hidden" name="tabla" value="' . self::esc($tabla) . '">';
        echo '<input class="form-control" type="text" name="campo" placeholder="Buscar..." value="' . self::esc($campo) . '">';
        echo '<select class="form-control" name="limit" style="max-width:100px">';
        foreach ([10, 50, 100, 200] as $n) {
            $sel = $n === $limit ? 'selected' : '';
            echo "<option value=\"$n\" $sel>$n</option>";
        }
        echo '</select>';
        echo '<button class="btn btn-primary">Filtrar</button>';
        echo '<a class="btn btn-success" hx-get="/bdSQLWeb/formInsert" hx-target="#main" hx-vals=\'{"tabla":"' . self::esc($tabla) . '"}\'>+ Nuevo</a>';
        echo '</form>';

        // Tabla
        echo '<table class="table table-sm table-bordered" id="table_' . self::esc($tabla) . '"><thead class="thead-light"><tr>';
        foreach ($columnas as $c) {
            echo '<th>' . self::esc($c) . '</th>';
        }
        echo '<th>Acciones</th></tr></thead><tbody>';

        foreach ($filas as $fila) {
            $pkVal = self::esc((string)($fila[$pk] ?? ''));
            echo '<tr>';
            foreach ($columnas as $c) {
                echo '<td>' . self::esc((string)($fila[$c] ?? '')) . '</td>';
            }
            echo '<td class="text-nowrap">';
            echo '<button class="btn btn-sm btn-warning" hx-get="/bdSQLWeb/formEdit" hx-target="#main" hx-vals=\''
                . json_encode(['tabla' => $tabla, 'pk' => $pk, 'id' => $pkVal], JSON_HEX_APOS) . '\'>Editar</button> ';
            echo '<button class="btn btn-sm btn-danger" hx-post="/bdSQLWeb/delete" hx-target="#tabla_' . self::esc($tabla) . '" hx-swap="outerHTML" '
                . 'hx-confirm="¿Borrar registro ' . $pkVal . '?" '
                . 'hx-vals=\'' . json_encode(['tabla' => $tabla, 'pk' => $pk, 'id' => $pkVal], JSON_HEX_APOS) . '\'>Borrar</button>';
            echo '</td></tr>';
        }
        echo '</tbody></table>';

        // Paginación
        $totalPaginas = (int)ceil($total / $limit);
        if ($totalPaginas > 1) {
            echo '<nav class="p-2"><ul class="pagination pagination-sm">';
            for ($i = 1; $i <= $totalPaginas; $i++) {
                $act = $i === $pagina ? 'active' : '';
                echo '<li class="page-item ' . $act . '">';
                echo '<a class="page-link" hx-post="/bdSQLWeb/tabla" hx-target="#tabla_' . self::esc($tabla) . '" hx-swap="outerHTML" '
                    . 'hx-vals=\'' . json_encode(['tabla' => $tabla, 'pagina' => $i, 'limit' => $limit, 'campo' => $campo], JSON_HEX_APOS) . '\'>'
                    . $i . '</a></li>';
            }
            echo '</ul></nav>';
        }

        echo '</section>';
    }

    /** Endpoint para hx-get /bdSQLWeb/tablas */
    public static function getTabla(array $p): void
    {
        $con = new ConsultasBD();
        self::renderTabla(
            $con,
            $p['tabla'] ?? '',
            (int)($p['limit'] ?? 50),
            (int)($p['pagina'] ?? 1),
            (string)($p['campo'] ?? '')
        );
    }

    /** ------------------------------------------------------------------ */
    /**  CREAR TABLA                                                        */
    /** ------------------------------------------------------------------ */

    public static function crearTabla(array $p): void
    {
        $con    = new ConsultasBD();
        $nombre = self::ident($p['nombre'] ?? '');
        // Definición libre de columnas — valida caracteres permitidos
        $def    = $p['columnas'] ?? '';
        if (!preg_match('/^[A-Za-z0-9_ ,()\'\"]+$/', $def)) {
            exit('Definición de columnas inválida');
        }
        $sql = "CREATE TABLE IF NOT EXISTS $nombre ($def)";
        $con->consultarRegistro($sql, []);
        header('HX-Redirect: /bdSQLWeb');
        exit;
    }

    /** ------------------------------------------------------------------ */
    /**  FORMULARIO INSERT                                                  */
    /** ------------------------------------------------------------------ */

    public static function formInsert(array $p): void
    {
        $con     = new ConsultasBD();
        $tabla   = self::ident($p['tabla'] ?? '');
        $columnas = self::columnasTabla($con, $tabla);
        $pk      = self::primaryKey($con, $tabla);

        echo '<div class="card"><div class="card-header">Insertar en ' . self::esc($tabla) . '</div><div class="card-body">';
        echo '<form hx-post="/bdSQLWeb/insert" hx-target="#main" hx-swap="innerHTML">';
        echo '<input type="hidden" name="tabla" value="' . self::esc($tabla) . '">';
        foreach ($columnas as $c) {
            if ($c === $pk) continue; // PK suele ser autoincremental
            echo '<div class="form-group"><label>' . self::esc($c) . '</label>';
            echo '<input class="form-control" name="cols[' . self::esc($c) . ']" value=""></div>';
        }
        echo '<button class="btn btn-success">Insertar</button> ';
        echo '<button type="button" class="btn btn-secondary" hx-get="/bdSQLWeb" hx-target="#main">Cancelar</button>';
        echo '</form></div></div>';
    }

    public static function insert(array $p): void
    {
        $con   = new ConsultasBD();
        $tabla = self::ident($p['tabla'] ?? '');
        $cols  = $p['cols'] ?? [];
        if (!$cols) exit('Sin datos');

        $nombres = [];
        $marcas  = [];
        $vals    = [];
        foreach ($cols as $c => $v) {
            $nombres[] = self::ident($c);
            $marcas[]  = '?';
            $vals[]    = $v;
        }
        $sql = "INSERT INTO $tabla (" . implode(',', $nombres) . ") VALUES (" . implode(',', $marcas) . ")";
        $con->consultarRegistro($sql, $vals);
        header('HX-Redirect: /bdSQLWeb');
        exit;
    }

    /** ------------------------------------------------------------------ */
    /**  FORMULARIO UPDATE                                                  */
    /** ------------------------------------------------------------------ */

    public static function formEdit(array $p): void
    {
        $con    = new ConsultasBD();
        $tabla  = self::ident($p['tabla'] ?? '');
        $pk     = self::ident($p['pk'] ?? 'id');
        $id     = $p['id'] ?? null;
        $cols   = self::columnasTabla($con, $tabla);
        $row    = $con->consultarRegistro("SELECT * FROM $tabla WHERE $pk = ? LIMIT 1", [$id])[0] ?? [];

        echo '<div class="card"><div class="card-header">Editar en ' . self::esc($tabla) . ' (id=' . self::esc((string)$id) . ')</div><div class="card-body">';
        echo '<form hx-post="/bdSQLWeb/update" hx-target="#main" hx-swap="innerHTML">';
        echo '<input type="hidden" name="tabla" value="' . self::esc($tabla) . '">';
        echo '<input type="hidden" name="pk" value="' . self::esc($pk) . '">';
        echo '<input type="hidden" name="id" value="' . self::esc((string)$id) . '">';
        foreach ($cols as $c) {
            $val = self::esc((string)($row[$c] ?? ''));
            $ro  = $c === $pk ? 'readonly' : '';
            echo '<div class="form-group"><label>' . self::esc($c) . '</label>';
            echo '<input class="form-control" name="cols[' . self::esc($c) . ']" value="' . $val . '" ' . $ro . '></div>';
        }
        echo '<button class="btn btn-primary">Guardar</button> ';
        echo '<button type="button" class="btn btn-secondary" hx-get="/bdSQLWeb" hx-target="#main">Cancelar</button>';
        echo '</form></div></div>';
    }

    public static function update(array $p): void
    {
        $con   = new ConsultasBD();
        $tabla = self::ident($p['tabla'] ?? '');
        $pk    = self::ident($p['pk'] ?? 'id');
        $id    = $p['id'] ?? null;
        $cols  = $p['cols'] ?? [];
        if (!$cols) exit('Sin datos');

        $sets = [];
        $vals = [];
        foreach ($cols as $c => $v) {
            if ($c === $pk) continue;
            $sets[] = self::ident($c) . ' = ?';
            $vals[] = $v;
        }
        $vals[] = $id;
        $con->consultarRegistro("UPDATE $tabla SET " . implode(',', $sets) . " WHERE $pk = ?", $vals);
        header('HX-Redirect: /bdSQLWeb');
        exit;
    }

    /** ------------------------------------------------------------------ */
    /**  DELETE                                                             */
    /** ------------------------------------------------------------------ */

    public static function delete(array $p): void
    {
        $con   = new ConsultasBD();
        $tabla = self::ident($p['tabla'] ?? '');
        $pk    = self::ident($p['pk'] ?? 'id');
        $id    = $p['id'] ?? null;
        $con->consultarRegistro("DELETE FROM $tabla WHERE $pk = ?", [$id]);

        // Devolvemos la tabla recargada (para hx-target con swap outerHTML)
        self::renderTabla($con, $tabla, 50, 1, '');
    }

    /** ------------------------------------------------------------------ */
    /**  DROP TABLE                                                         */
    /** ------------------------------------------------------------------ */

    public static function dropTabla(array $p): void
    {
        $con   = new ConsultasBD();
        $tabla = self::ident($p['tabla'] ?? '');
        $con->consultarRegistro("DROP TABLE $tabla", []);
        header('HX-Redirect: /bdSQLWeb');
        exit;
    }
}



 
   
   
 
