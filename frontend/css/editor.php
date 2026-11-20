
* { box-sizing: border-box; }
html, body { margin:0; height:100%; font-family: system-ui, sans-serif; }
.ce-body { background:#1e1e1e; color:#ddd; overflow:hidden; }
#ce-app { display:flex; height:100vh; }

#ce-sidebar {
  width: 260px;
  background:#252526;
  border-right:1px solid #333;
  display:flex; flex-direction:column;
  overflow:hidden;
}
.ce-sidebar-header {
  display:flex; justify-content:space-between; align-items:center;
  padding:8px 10px; font-size:11px; font-weight:600;
  letter-spacing:.5px; color:#aaa;
  background:#2d2d30; border-bottom:1px solid #333;
}
#ce-tree, #ce-plugins-list { overflow-y:auto; flex:1; padding:6px; }
#ce-plugins-list { flex:0 0 auto; max-height:160px; }

.ce-tree, .ce-tree ul { list-style:none; margin:0; padding-left:12px; }
.ce-tree li { padding:2px 0; font-size:13px; cursor:pointer; }
.ce-file:hover { background:#094771; border-radius:3px; }
.ce-dir summary { cursor:pointer; }
.ce-dir summary::-webkit-details-marker { display:none; }

#ce-main { flex:1; display:flex; flex-direction:column; min-width:0; }
#ce-tabs {
  display:flex; background:#252526; overflow-x:auto; border-bottom:1px solid #333;
}
.ce-tab {
  background:#2d2d30; border:none; color:#ccc;
  padding:6px 12px; font-size:12px; cursor:pointer;
  border-right:1px solid #333; white-space:nowrap;
}
.ce-tab.active { background:#1e1e1e; color:#fff; border-top:1px solid #007acc; }
.ce-close { margin-left:8px; opacity:.6; }
.ce-close:hover { opacity:1; color:#f55; }
.ce-toolbar {
  display:flex; gap:6px; padding:6px 10px; background:#2d2d30;
  border-bottom:1px solid #333; align-items:center;
}
#ce-editor { flex:1; min-height:0; }