
const CE = (() => {
  const cfg = window.CE_CFG || {};
  let editor = null;
  let currentPath = null;
  const tabs = new Map(); // path -> { content, dirty, model }

  function setStatus(msg) {
    const el = document.getElementById('ce-status');
    if (el) el.textContent = msg;
  }

  // Inicializar Monaco
  require.config({ paths: { vs: 'https://cdn.jsdelivr.net/npm/monaco-editor@0.49.0/min/vs' }});
  require(['vs/editor/editor.main'], () => {
    editor = monaco.editor.create(document.getElementById('ce-editor'), {
      value: '',
      language: 'plaintext',
      theme: cfg.theme || 'vs-dark',
      fontSize: cfg.fontSize || 14,
      tabSize: cfg.tabSize || 4,
      minimap: { enabled: cfg.minimap !== false },
      wordWrap: cfg.wordWrap || 'off',
      lineNumbers: cfg.lineNumbers || 'on',
      automaticLayout: true,
    });

    editor.onDidChangeModelContent(() => {
      if (!currentPath) return;
      const t = tabs.get(currentPath);
      if (!t) return;
      const v = editor.getValue();
      if (v !== t.content) {
        t.content = v;
        t.dirty = true;
        renderTabs();
        setStatus('Modificado');
        if (cfg.autoSave) save();
      }
    });

    // Ctrl+S
    editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyCode.KeyS, save);
  });

  function langFromExt(ext) {
    const map = {
      php:'php', js:'javascript', ts:'typescript', json:'json', html:'html',
      htm:'html', css:'css', scss:'scss', less:'less', md:'markdown',
      xml:'xml', yml:'yaml', yaml:'yaml', sql:'sql', py:'python',
      rb:'ruby', go:'go', rs:'rust', java:'java', c:'c', cpp:'cpp',
      h:'c', sh:'shell', ini:'ini', twig:'twig', vue:'html', jsx:'javascript', tsx:'typescript'
    };
    return map[ext] || 'plaintext';
  }

  async function open(path) {
    if (!editor) return;
    if (!tabs.has(path)) {
      const r = await fetch(`${cfg.base}/file/${encodeURIComponent(path)}`);
      const data = await r.json();
      if (!data.ok) { alert(data.error); return; }
      tabs.set(path, { content: data.content, dirty: false, model: null, ext: data.ext });
    }
    const t = tabs.get(path);
    if (!t.model) {
      t.model = monaco.editor.createModel(t.content, langFromExt(t.ext));
    }
    currentPath = path;
    editor.setModel(t.model);
    renderTabs();
    setStatus(path);
  }

  async function save() {
    if (!currentPath || !editor) return;
    const t = tabs.get(currentPath);
    if (!t) return;
    setStatus('Guardando...');
    const r = await fetch(`${cfg.base}/file/${encodeURIComponent(currentPath)}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ content: editor.getValue() })
    });
    const data = await r.json();
    if (data.ok) {
      t.dirty = false;
      t.content = editor.getValue();
      renderTabs();
      setStatus('Guardado ✓');
    } else {
      setStatus('Error: ' + data.error);
    }
  }

  function cerrarTab(path) {
    tabs.delete(path);
    if (currentPath === path) {
      currentPath = null;
      if (editor) editor.setModel(monaco.editor.createModel('', 'plaintext'));
    }
    renderTabs();
  }

  function renderTabs() {
    const el = document.getElementById('ce-tabs');
    el.innerHTML = '';
    for (const [path, t] of tabs) {
      const b = document.createElement('button');
      b.className = 'ce-tab' + (path === currentPath ? ' active' : '');
      b.innerHTML = `${t.dirty ? '● ' : ''}${path.split('/').pop()} <span class="ce-close">×</span>`;
      b.onclick = (e) => {
        if (e.target.classList.contains('ce-close')) { cerrarTab(path); }
        else open(path);
      };
      el.appendChild(b);
    }
  }

  async function newFile() {
    const name = prompt('Nombre del archivo (ej: src/app.js):');
    if (!name) return;
    const r = await fetch(`${cfg.base}/create`, {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ path: name, type: 'file' })
    });
    const d = await r.json();
    if (d.ok) { htmx.trigger('#ce-tree', 'load'); open(name); }
    else alert(d.error);
  }

  async function newFolder() {
    const name = prompt('Nombre de la carpeta:');
    if (!name) return;
    const r = await fetch(`${cfg.base}/create`, {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ path: name, type: 'dir' })
    });
    const d = await r.json();
    if (d.ok) htmx.trigger('#ce-tree', 'load');
    else alert(d.error);
  }

  function format() {
    if (editor) editor.getAction('editor.action.formatDocument').run();
  }
  function find() {
    if (editor) editor.getAction('actions.find').run();
  }

  return { open, save, newFile, newFolder, format, find, cerrarTab };
})();
window.CE = CE;