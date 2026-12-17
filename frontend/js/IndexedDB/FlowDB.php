// FlowDB.js
// Versión JS de FlowDB para IndexedDB.
// API encadenable similar a la del backend PHP.

class FlowDB {
  constructor(dbName = 'FlowDB', version = 1) {
    this.dbName = dbName;
    this.version = version;
    this.db = null;
    this.consultaArray = {
      tabla: null,
      campos: ['*'],
      where: [],
      groupBy: [],
      having: [],
      join: [],
      orderBy: null,
      limit: null,
      offset: 0,
      valores: null
    };
    this.modelo = null;
  }

  // ============ Conexión ============
  static async conf(dbName, version = 1, stores = []) {
    const inst = new FlowDB(dbName, version);
    await inst._open(stores);
    return inst;
  }

  _open(stores = []) {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(this.dbName, this.version);
      req.onupgradeneeded = (e) => {
        const db = e.target.result;
        stores.forEach((s) => {
          if (!db.objectStoreNames.contains(s)) {
            db.createObjectStore(s, { keyPath: 'id', autoIncrement: true });
          }
        });
      };
      req.onsuccess = (e) => {
        this.db = e.target.result;
        resolve(this.db);
      };
      req.onerror = (e) => reject(e.target.error);
    });
  }

  _store(name) {
    const tx = this.db.transaction(name, 'readwrite');
    return tx.objectStore(name);
  }

  // ============ Configuración del modelo/tabla ============
  tabla(nombre) {
    this.consultaArray.tabla = nombre;
    return this;
  }

  campos(campos) {
    this.consultaArray.campos = Array.isArray(campos) ? campos : [campos];
    return this;
  }

  valores(valores) {
    this.consultaArray.valores = valores;
    return this;
  }

  // ============ Cláusulas ============
  limit(n, offset = 0) {
    if (n === 0) return this;
    this.consultaArray.limit = n;
    this.consultaArray.offset = offset;
    return this;
  }

  orderBy(campo, direccion = 'DESC') {
    this.consultaArray.orderBy = { campo, direccion: direccion.toUpperCase() };
    return this;
  }

  groupBy(campo) {
    this.consultaArray.groupBy.push(campo);
    return this;
  }

  having(condiciones) {
    this.consultaArray.having = this.consultaArray.having.concat(
      this._buildWhere(condiciones)
    );
    return this;
  }

  // ============ Joins (simulados en memoria) ============
  join(tipo, tabla, on) {
    this.consultaArray.join.push({
      type: tipo.toUpperCase(),
      table: tabla,
      on
    });
    return this;
  }
  innerJoin(t, w) { return this.join('INNER', t, w); }
  leftJoin(t, w)  { return this.join('LEFT', t, w); }
  rightJoin(t, w) { return this.join('RIGHT', t, w); }
  fullJoin(t, w)  { return this.join('FULL', t, w); }
  crossJoin(t, w) { return this.join('CROSS', t, w); }
  selfJoin(t, w)  { return this.join('SELF', t, w); }

  // ============ WHERE ============
  _buildWhere(where) {
    const result = [];
    for (const [campo, valor] of Object.entries(where || {})) {
      if (Array.isArray(valor) && valor.length === 2 && !Array.isArray(valor[0])) {
        const [operador, val] = valor;
        const op = String(operador).toUpperCase();
        const item = { campo, operador: op, valor: val };
        if (op === 'BETWEEN') {
          item.valor1 = val[0];
          item.valor2 = val[1];
        } else if (op === 'IN') {
          item.valores = val;
        } else if (op === 'IN_SUBQUERY') {
          item.campo = val[0];
          item.subquery = val[1];
        } else if (op === 'EXISTS') {
          item.subquery = val;
        }
        result.push(item);
      } else {
        result.push({ campo, operador: '=', valor });
      }
    }
    return result;
  }

  where(where) {
    this.consultaArray.where.push(...this._buildWhere(where));
    return this;
  }

  orWhere(where) {
    this.consultaArray.where.push({ OR: this._buildWhere(where) });
    return this;
  }

  // ============ Evaluación de condiciones ============
  _matchWhere(registro, condiciones) {
    if (!condiciones || condiciones.length === 0) return true;

    return condiciones.every((cond) => {
      if (cond.OR) {
        return cond.OR.some((c) => this._matchCondition(registro, c));
      }
      return this._matchCondition(registro, cond);
    });
  }

  _matchCondition(registro, cond) {
    const valorReg = registro[cond.campo];
    const val = cond.valor;
    switch (cond.operador) {
      case '=': return valorReg === val;
      case '!=': case '<>': return valorReg !== val;
      case '>': return valorReg > val;
      case '<': return valorReg < val;
      case '>=': return valorReg >= val;
      case '<=': return valorReg <= val;
      case 'LIKE': {
        const regex = new RegExp('^' + String(val).replace(/%/g, '.*').replace(/_/g, '.') + '$');
        return regex.test(String(valorReg));
      }
      case 'IN': return (cond.valores || []).includes(valorReg);
      case 'BETWEEN':
        return valorReg >= cond.valor1 && valorReg <= cond.valor2;
      case 'EXISTS': return valorReg != null;
      case 'IN_SUBQUERY': return true; // No soportado en IDB
      default: return false;
    }
  }

  // ============ Ordenación y paginación ============
  _applyOrder(registros) {
    const ob = this.consultaArray.orderBy;
    if (!ob) return registros;
    const { campo, direccion } = ob;
    return [...registros].sort((a, b) => {
      const va = a[campo], vb = b[campo];
      if (va == null) return 1;
      if (vb == null) return -1;
      if (va < vb) return direccion === 'ASC' ? -1 : 1;
      if (va > vb) return direccion === 'ASC' ? 1 : -1;
      return 0;
    });
  }

  _applyLimit(registros) {
    const { limit, offset } = this.consultaArray;
    if (limit == null) return registros;
    return registros.slice(offset || 0, (offset || 0) + limit);
  }

  _applyFields(registros) {
    const campos = this.consultaArray.campos;
    if (!campos || (campos.length === 1 && campos[0] === '*')) return registros;
    return registros.map((r) => {
      const out = {};
      campos.forEach((c) => { if (c in r) out[c] = r[c]; });
      return out;
    });
  }

  // ============ Ejecución CRUD ============
  async consultar() {
    const tabla = this.consultaArray.tabla;
    if (!tabla) throw new Error('No se ha definido la tabla');
    const store = this._store(tabla);

    const registros = await new Promise((resolve, reject) => {
      const req = store.getAll();
      req.onsuccess = () => resolve(req.result);
      req.onerror = (e) => reject(e.target.error);
    });

    let resultado = registros.filter((r) =>
      this._matchWhere(r, this.consultaArray.where)
    );

    resultado = this._applyOrder(resultado);
    resultado = this._applyLimit(resultado);
    resultado = this._applyFields(resultado);

    return resultado;
  }

  async registrar(datos) {
    const tabla = this.consultaArray.tabla;
    if (!tabla) throw new Error('No se ha definido la tabla');
    const store = this._store(tabla);
    return new Promise((resolve, reject) => {
      const req = store.add(datos);
      req.onsuccess = () => resolve(req.result);
      req.onerror = (e) => reject(e.target.error);
    });
  }

  async editar(datos, where) {
    const tabla = this.consultaArray.tabla;
    if (!tabla) throw new Error('No se ha definido la tabla');
    const store = this._store(tabla);

    const registros = await new Promise((resolve, reject) => {
      const req = store.getAll();
      req.onsuccess = () => resolve(req.result);
      req.onerror = (e) => reject(e.target.error);
    });

    const matches = registros.filter((r) =>
      this._matchWhere(r, this._buildWhere(where))
    );

    for (const reg of matches) {
      const actualizado = { ...reg, ...datos };
      await new Promise((resolve, reject) => {
        const req = store.put(actualizado);
        req.onsuccess = () => resolve();
        req.onerror = (e) => reject(e.target.error);
      });
    }
    return matches.length;
  }

  async eliminar(where) {
    const tabla = this.consultaArray.tabla;
    if (!tabla) throw new Error('No se ha definido la tabla');
    const store = this._store(tabla);

    const registros = await new Promise((resolve, reject) => {
      const req = store.getAll();
      req.onsuccess = () => resolve(req.result);
      req.onerror = (e) => reject(e.target.error);
    });

    const matches = registros.filter((r) =>
      this._matchWhere(r, this._buildWhere(where))
    );

    for (const reg of matches) {
      await new Promise((resolve, reject) => {
        const req = store.delete(reg[store.keyPath]);
        req.onsuccess = () => resolve();
        req.onerror = (e) => reject(e.target.error);
      });
    }
    return matches.length;
  }

  // ============ API encadenable (equivalente a get/post/put/delete) ============
  async get(where = {}) {
    if (where && Object.keys(where).length) this.where(where);
    const res = await this.consultar();
    this.reset();
    return res;
  }

  async post(valores) {
    if (!this.consultaArray.tabla) throw new Error('No se ha definido la tabla');
    const id = await this.registrar(valores);
    this.reset();
    return id;
  }

  async put(where = {}) {
    if (!this.consultaArray.valores)
      throw new Error('No hay valores para actualizar (usa .valores(...))');
    const res = await this.editar(this.consultaArray.valores, where);
    this.reset();
    return res;
  }

  async patch(where = {}, campos = ['*']) {
    const tabla = this.consultaArray.tabla;
    const res = await this.put(where);
    this.tabla(tabla).campos(campos);
    return res;
  }

  async delete(where = {}) {
    const res = await this.eliminar(where);
    this.reset();
    return res;
  }

  async head(where = {}) {
    if (where && Object.keys(where).length) this.where(where);
    const res = await this.consultar();
    this.reset();
    return res.length > 0;
  }

  // ============ Reset ============
  reset() {
    this.consultaArray = {
      tabla: this.consultaArray.tabla, // conservamos la tabla
      campos: ['*'],
      where: [],
      groupBy: [],
      having: [],
      join: [],
      orderBy: null,
      limit: null,
      offset: 0,
      valores: null
    };
    return this;
  }
}

//export default FlowDB;