<?php
/**
 * cables.php — Gerenciamento de cabos
 */
require_once __DIR__ . '/db.php';

$error  = null;
$cabos  = [];
$ativos = [];

try {
    $cabos = dbQuery("
        SELECT c.*,
               ao.hostname AS origem_hostname, ao.rack_id AS origem_rack,
               ad.hostname AS destino_hostname, ad.rack_id AS destino_rack,
               ro.nome AS rack_origem_nome, rd.nome AS rack_destino_nome
        FROM cabos c
        JOIN ativos ao ON ao.id = c.origem_ativo_id
        JOIN ativos ad ON ad.id = c.destino_ativo_id
        JOIN racks ro  ON ro.id = ao.rack_id
        JOIN racks rd  ON rd.id = ad.rack_id
        ORDER BY c.id DESC
    ");
    $ativos = dbQuery("
        SELECT a.id, CONCAT(r.nome, ' — ', a.hostname) AS label
        FROM ativos a JOIN racks r ON r.id = a.rack_id
        ORDER BY r.nome, a.hostname
    ");
} catch (PDOException $e) {
    $error = htmlspecialchars($e->getMessage());
}

$tipos_cabo = ['ethernet_cat5e','ethernet_cat6','ethernet_cat6a','fibra_om3','fibra_om4','fibra_os2','dac','power','console','outro'];
$cores      = ['azul','verde','amarelo','vermelho','laranja','cinza','preto','branco','roxo'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cabos — Rack Manager</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .cable-color-dot { display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:5px; vertical-align:middle; }
    .color-azul    { background:#1d6cff; }
    .color-verde   { background:#2da44e; }
    .color-amarelo { background:#d4a017; }
    .color-vermelho{ background:#da3633; }
    .color-laranja { background:#e36209; }
    .color-cinza   { background:#6e7681; }
    .color-preto   { background:#21262d; border:1px solid #444; }
    .color-branco  { background:#f0f6fc; border:1px solid #444; }
    .color-roxo    { background:#8957e5; }
  </style>
</head>
<body>

<nav class="navbar">
  <div class="navbar-brand">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
    Rack Manager
  </div>
  <ul class="navbar-links">
    <li><a href="index.php"><span>Dashboard</span></a></li>
    <li><a href="racks.php"><span>Racks</span></a></li>
    <li><a href="assets.php"><span>Ativos</span></a></li>
    <li><a href="cables.php" class="active"><span>Cabos</span></a></li>
  </ul>
  <div class="navbar-right"><?= date('d/m/Y H:i') ?></div>
</nav>

<div class="page-wrapper">
<div class="container">

  <div class="page-header">
    <h1>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3H5a2 2 0 00-2 2v3m18 0V5a2 2 0 00-2-2h-3M3 16v3a2 2 0 002 2h3m8 0h3a2 2 0 002-2v-3"/></svg>
      Cabos
    </h1>
    <button class="btn btn-primary" onclick="openCableModal()">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      Registrar Cabo
    </button>
  </div>

  <?php if ($error): ?>
  <div style="background:rgba(248,81,73,.15);border:1px solid var(--danger);border-radius:var(--radius);padding:1rem;color:#ff7b72;margin-bottom:1rem;"><?= $error ?></div>
  <?php endif; ?>

  <div class="filter-bar">
    <input type="text" class="search-input" id="searchCables" placeholder="Buscar hostname, porta…" oninput="filterCables()">
    <span id="cableCount" style="color:var(--text-muted);font-size:0.85rem;margin-left:auto;"></span>
  </div>

  <div class="table-wrapper">
    <table class="data-table">
      <thead>
        <tr>
          <th>Origem</th>
          <th>Porta Orig.</th>
          <th>Destino</th>
          <th>Porta Dest.</th>
          <th>Tipo</th>
          <th>Cor</th>
          <th>Comprimento</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="cablesBody">
        <?php if (empty($cabos)): ?>
        <tr><td colspan="8" class="text-center" style="padding:2rem;color:var(--text-muted);">Nenhum cabo registrado.</td></tr>
        <?php else: foreach ($cabos as $c): ?>
        <tr class="cable-row"
            data-origem="<?= strtolower(htmlspecialchars($c['origem_hostname'])) ?>"
            data-destino="<?= strtolower(htmlspecialchars($c['destino_hostname'])) ?>">
          <td>
            <div style="font-weight:600;"><?= htmlspecialchars($c['origem_hostname']) ?></div>
            <div style="font-size:0.78rem;color:var(--text-muted);"><?= htmlspecialchars($c['rack_origem_nome']) ?></div>
          </td>
          <td class="col-mono" style="font-size:0.82rem;"><?= htmlspecialchars($c['origem_porta'] ?: '—') ?></td>
          <td>
            <div style="font-weight:600;"><?= htmlspecialchars($c['destino_hostname']) ?></div>
            <div style="font-size:0.78rem;color:var(--text-muted);"><?= htmlspecialchars($c['rack_destino_nome']) ?></div>
          </td>
          <td class="col-mono" style="font-size:0.82rem;"><?= htmlspecialchars($c['destino_porta'] ?: '—') ?></td>
          <td><span class="badge badge-outro" style="text-transform:none;"><?= htmlspecialchars(str_replace('_',' ',$c['tipo_cabo'])) ?></span></td>
          <td>
            <span class="cable-color-dot color-<?= htmlspecialchars($c['cor']) ?>"></span>
            <?= htmlspecialchars(ucfirst($c['cor'])) ?>
          </td>
          <td style="color:var(--text-muted);"><?= $c['comprimento_m'] ? $c['comprimento_m'] . ' m' : '—' ?></td>
          <td>
            <button class="btn btn-danger btn-sm btn-icon" onclick="deleteCable(<?= $c['id'] ?>)" title="Remover">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/></svg>
            </button>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

</div>
</div>

<!-- MODAL CABO -->
<div class="modal-overlay" id="cableModal">
  <div class="modal">
    <div class="modal-header">
      <h2>Registrar Cabo</h2>
      <button class="btn btn-secondary btn-sm btn-icon" onclick="closeCableModal()">✕</button>
    </div>
    <form id="cableForm" onsubmit="saveCable(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group">
            <label>Ativo de Origem *</label>
            <select class="form-control" name="origem_ativo_id" required>
              <option value="">Selecione…</option>
              <?php foreach ($ativos as $a): ?>
              <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Porta de Origem</label>
            <input type="text" class="form-control" name="origem_porta" placeholder="eth0, Gi0/1…">
          </div>
          <div class="form-group">
            <label>Ativo de Destino *</label>
            <select class="form-control" name="destino_ativo_id" required>
              <option value="">Selecione…</option>
              <?php foreach ($ativos as $a): ?>
              <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Porta de Destino</label>
            <input type="text" class="form-control" name="destino_porta" placeholder="eth0, Gi0/1…">
          </div>
          <div class="form-group">
            <label>Tipo de Cabo</label>
            <select class="form-control" name="tipo_cabo">
              <?php foreach ($tipos_cabo as $t): ?>
              <option value="<?= $t ?>"><?= str_replace('_',' ',$t) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Cor</label>
            <select class="form-control" name="cor">
              <?php foreach ($cores as $cor): ?>
              <option value="<?= $cor ?>"><?= ucfirst($cor) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Comprimento (m)</label>
            <input type="number" class="form-control" name="comprimento_m" step="0.1" min="0" placeholder="1.5">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeCableModal()">Cancelar</button>
        <button type="submit" class="btn btn-primary">Registrar</button>
      </div>
    </form>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
function updateCableCount() {
  const vis = [...document.querySelectorAll('.cable-row')].filter(r => r.style.display !== 'none').length;
  const tot = document.querySelectorAll('.cable-row').length;
  document.getElementById('cableCount').textContent = `${vis} de ${tot} cabo(s)`;
}

function filterCables() {
  const s = document.getElementById('searchCables').value.toLowerCase();
  document.querySelectorAll('.cable-row').forEach(row => {
    const match = !s || row.dataset.origem.includes(s) || row.dataset.destino.includes(s);
    row.style.display = match ? '' : 'none';
  });
  updateCableCount();
}

function openCableModal()  { document.getElementById('cableModal').classList.add('open'); }
function closeCableModal() { document.getElementById('cableModal').classList.remove('open'); }

async function saveCable(e) {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  try {
    const res  = await fetch('api.php?action=add_cable', {
      method: 'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(data)
    });
    const json = await res.json();
    if (json.success) {
      showToast('Cabo registrado!', 'success');
      closeCableModal();
      setTimeout(() => location.reload(), 700);
    } else {
      showToast(json.message || 'Erro.', 'error');
    }
  } catch (err) { showToast('Erro: ' + err.message, 'error'); }
}

async function deleteCable(id) {
  if (!confirm('Remover este cabo?')) return;
  try {
    const res  = await fetch('api.php?action=delete_cable', {
      method: 'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({id})
    });
    const json = await res.json();
    if (json.success) { showToast('Cabo removido.', 'success'); setTimeout(() => location.reload(), 600); }
    else showToast(json.message, 'error');
  } catch (err) { showToast('Erro: ' + err.message, 'error'); }
}

function showToast(msg, type='info') {
  const c=document.getElementById('toastContainer');
  const t=document.createElement('div'); t.className=`toast toast-${type}`; t.textContent=msg;
  c.appendChild(t); setTimeout(()=>t.remove(),4000);
}

document.getElementById('cableModal').addEventListener('click', e => { if(e.target===e.currentTarget) closeCableModal(); });
document.addEventListener('keydown', e => { if(e.key==='Escape') closeCableModal(); });
document.addEventListener('DOMContentLoaded', updateCableCount);
</script>
</body>
</html>
