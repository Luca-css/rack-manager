<?php
/**
 * assets.php — CRUD de ativos de datacenter
 */
require_once __DIR__ . '/db.php';

$error     = null;
$ativos    = [];
$racks     = [];
$rack_filter = isset($_GET['rack_id']) ? (int)$_GET['rack_id'] : 0;
$highlight   = isset($_GET['highlight']) ? (int)$_GET['highlight'] : 0;
$edit_id     = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$edit_ativo  = null;

try {
    $racks = dbQuery("SELECT id, nome FROM racks ORDER BY nome");

    if ($rack_filter > 0) {
        $ativos = dbQuery(
            "SELECT a.*, r.nome AS rack_nome
             FROM ativos a JOIN racks r ON r.id = a.rack_id
             WHERE a.rack_id = ? ORDER BY a.posicao_u",
            [$rack_filter]
        );
    } else {
        $ativos = dbQuery("
            SELECT a.*, r.nome AS rack_nome
            FROM ativos a JOIN racks r ON r.id = a.rack_id
            ORDER BY r.nome, a.posicao_u
        ");
    }

    if ($edit_id > 0) {
        $edit_ativo = dbQueryOne("SELECT * FROM ativos WHERE id = ?", [$edit_id]);
    }
} catch (PDOException $e) {
    $error = 'Erro ao consultar banco de dados: ' . htmlspecialchars($e->getMessage());
}

function badgeTipo(string $tipo): string {
    $map = ['servidor'=>'servidor','switch'=>'switch','pdu'=>'pdu','patch_panel'=>'patch-panel',
            'firewall'=>'firewall','storage'=>'storage','kvm'=>'kvm','outro'=>'outro'];
    $cls = $map[$tipo] ?? 'outro';
    return "<span class=\"badge badge-{$cls}\">" . htmlspecialchars(str_replace('_',' ',$tipo)) . "</span>";
}
function badgeStatus(string $s): string {
    return "<span class=\"badge badge-{$s}\">" . htmlspecialchars($s) . "</span>";
}

$tipos  = ['servidor','switch','pdu','patch_panel','firewall','storage','kvm','outro'];
$status = ['ativo','manutencao','descomissionado','reservado'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ativos — Rack Manager</title>
  <link rel="stylesheet" href="style.css">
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
    <li><a href="assets.php" class="active"><span>Ativos</span></a></li>
    <li><a href="cables.php"><span>Cabos</span></a></li>
  </ul>
  <div class="navbar-right"><?= date('d/m/Y H:i') ?></div>
</nav>

<div class="page-wrapper">
<div class="container">

  <div class="page-header">
    <h1>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
      Ativos
      <?php if ($rack_filter > 0): ?>
      <span style="font-size:.85rem;color:var(--text-muted);font-weight:400;">— <?= htmlspecialchars(array_column($racks,'nome','id')[$rack_filter] ?? "Rack #{$rack_filter}") ?></span>
      <?php endif; ?>
    </h1>
    <button class="btn btn-primary" onclick="openModal()">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      Novo Ativo
    </button>
  </div>

  <?php if ($error): ?>
  <div style="background:rgba(248,81,73,.15);border:1px solid var(--danger);border-radius:var(--radius);padding:1rem;color:#ff7b72;margin-bottom:1rem;"><?= $error ?></div>
  <?php endif; ?>

  <!-- Filtros -->
  <div class="filter-bar">
    <input type="text" class="search-input" id="searchAssets" placeholder="Buscar hostname, IP, modelo..." oninput="filterTable()">
    <select class="form-control" id="filterRack" onchange="filterTable()" style="width:auto;">
      <option value="">Todos os racks</option>
      <?php foreach ($racks as $r): ?>
      <option value="<?= $r['id'] ?>" <?= $rack_filter == $r['id'] ? 'selected' : '' ?>><?= htmlspecialchars($r['nome']) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="form-control" id="filterTipo" onchange="filterTable()" style="width:auto;">
      <option value="">Todos os tipos</option>
      <?php foreach ($tipos as $t): ?>
      <option value="<?= $t ?>"><?= ucfirst(str_replace('_',' ',$t)) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="form-control" id="filterStatus" onchange="filterTable()" style="width:auto;">
      <option value="">Todos os status</option>
      <?php foreach ($status as $s): ?>
      <option value="<?= $s ?>"><?= ucfirst($s) ?></option>
      <?php endforeach; ?>
    </select>
    <span id="countLabel" style="color:var(--text-muted);font-size:0.85rem;margin-left:auto;"></span>
  </div>

  <!-- Tabela -->
  <div class="table-wrapper">
    <table class="data-table" id="assetsTable">
      <thead>
        <tr>
          <th>Hostname</th>
          <th>Tipo</th>
          <th>Rack</th>
          <th>U</th>
          <th>Fabricante / Modelo</th>
          <th>Nº Série</th>
          <th>IP Gerência</th>
          <th>Status</th>
          <th style="width:100px;">Ações</th>
        </tr>
      </thead>
      <tbody id="assetsBody">
        <?php if (empty($ativos)): ?>
        <tr><td colspan="9" class="text-center" style="padding:2rem;color:var(--text-muted);">Nenhum ativo encontrado.</td></tr>
        <?php else: foreach ($ativos as $a): ?>
        <tr class="asset-row"
            id="row-<?= $a['id'] ?>"
            data-hostname="<?= strtolower(htmlspecialchars($a['hostname'])) ?>"
            data-ip="<?= htmlspecialchars($a['ip_gerencia']) ?>"
            data-modelo="<?= strtolower(htmlspecialchars($a['modelo'])) ?>"
            data-rack="<?= $a['rack_id'] ?>"
            data-tipo="<?= $a['tipo'] ?>"
            data-status="<?= $a['status'] ?>"
            style="<?= $highlight == $a['id'] ? 'background:rgba(0,212,255,0.07);' : '' ?>">
          <td><strong><?= htmlspecialchars($a['hostname']) ?></strong></td>
          <td><?= badgeTipo($a['tipo']) ?></td>
          <td><a href="rack-view.php?id=<?= $a['rack_id'] ?>"><?= htmlspecialchars($a['rack_nome']) ?></a></td>
          <td class="col-mono" style="color:var(--text-muted);"><?= $a['posicao_u'] ?>U</td>
          <td style="font-size:0.83rem;"><?= htmlspecialchars($a['fabricante'] . ' ' . $a['modelo']) ?></td>
          <td class="col-mono" style="font-size:0.8rem;color:var(--text-muted);"><?= htmlspecialchars($a['numero_serie'] ?: '—') ?></td>
          <td class="col-mono" style="font-size:0.82rem;"><?= htmlspecialchars($a['ip_gerencia'] ?: '—') ?></td>
          <td><?= badgeStatus($a['status']) ?></td>
          <td>
            <div class="flex gap-1">
              <button class="btn btn-secondary btn-sm btn-icon" onclick='openModal(<?= htmlspecialchars(json_encode($a)) ?>)' title="Editar">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
              </button>
              <button class="btn btn-danger btn-sm btn-icon" onclick="deleteAsset(<?= $a['id'] ?>, '<?= htmlspecialchars($a['hostname']) ?>')" title="Excluir">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

</div>
</div>

<!-- MODAL ADD/EDIT ATIVO -->
<div class="modal-overlay" id="assetModal">
  <div class="modal">
    <div class="modal-header">
      <h2 id="modalTitle">Novo Ativo</h2>
      <button class="btn btn-secondary btn-sm btn-icon" onclick="closeModal()">✕</button>
    </div>
    <form id="assetForm" onsubmit="saveAsset(event)">
      <input type="hidden" id="assetId" name="id">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group col-span-2">
            <label>Hostname *</label>
            <input type="text" class="form-control" id="fHostname" name="hostname" placeholder="SRV-PROD-01" required>
          </div>
          <div class="form-group">
            <label>Tipo *</label>
            <select class="form-control" id="fTipo" name="tipo" required>
              <?php foreach ($tipos as $t): ?>
              <option value="<?= $t ?>"><?= ucfirst(str_replace('_',' ',$t)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Rack *</label>
            <select class="form-control" id="fRack" name="rack_id" required>
              <?php foreach ($racks as $r): ?>
              <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Fabricante</label>
            <input type="text" class="form-control" id="fFabricante" name="fabricante" placeholder="Dell, HP, Cisco…">
          </div>
          <div class="form-group">
            <label>Modelo</label>
            <input type="text" class="form-control" id="fModelo" name="modelo" placeholder="PowerEdge R740">
          </div>
          <div class="form-group">
            <label>Número de Série</label>
            <input type="text" class="form-control" id="fSerie" name="numero_serie" placeholder="ABC12345">
          </div>
          <div class="form-group">
            <label>IP de Gerência</label>
            <input type="text" class="form-control" id="fIP" name="ip_gerencia" placeholder="10.10.1.100">
          </div>
          <div class="form-group">
            <label>Posição U *</label>
            <input type="number" class="form-control" id="fPosU" name="posicao_u" min="1" max="99" value="1" required>
          </div>
          <div class="form-group">
            <label>Altura (U) *</label>
            <input type="number" class="form-control" id="fAltU" name="altura_u" min="1" max="20" value="1" required>
          </div>
          <div class="form-group">
            <label>Status</label>
            <select class="form-control" id="fStatus" name="status">
              <?php foreach ($status as $s): ?>
              <option value="<?= $s ?>"><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group col-span-2">
            <label>Observações</label>
            <textarea class="form-control" id="fObs" name="observacoes" rows="2" placeholder="Notas adicionais…"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
// Contagem de linhas visíveis
function updateCount() {
  const visible = [...document.querySelectorAll('.asset-row')].filter(r => r.style.display !== 'none').length;
  const total   = document.querySelectorAll('.asset-row').length;
  document.getElementById('countLabel').textContent = `${visible} de ${total} ativo(s)`;
}

function filterTable() {
  const search = document.getElementById('searchAssets').value.toLowerCase();
  const rack   = document.getElementById('filterRack').value;
  const tipo   = document.getElementById('filterTipo').value;
  const status = document.getElementById('filterStatus').value;

  document.querySelectorAll('.asset-row').forEach(row => {
    const textMatch   = !search || row.dataset.hostname.includes(search)
                          || row.dataset.ip.includes(search)
                          || row.dataset.modelo.includes(search);
    const rackMatch   = !rack   || row.dataset.rack === rack;
    const tipoMatch   = !tipo   || row.dataset.tipo === tipo;
    const statusMatch = !status || row.dataset.status === status;
    row.style.display = (textMatch && rackMatch && tipoMatch && statusMatch) ? '' : 'none';
  });
  updateCount();
}

function openModal(a = null) {
  document.getElementById('assetForm').reset();
  if (a) {
    document.getElementById('modalTitle').textContent = 'Editar Ativo';
    document.getElementById('assetId').value   = a.id;
    document.getElementById('fHostname').value = a.hostname;
    document.getElementById('fTipo').value     = a.tipo;
    document.getElementById('fRack').value     = a.rack_id;
    document.getElementById('fFabricante').value = a.fabricante || '';
    document.getElementById('fModelo').value   = a.modelo || '';
    document.getElementById('fSerie').value    = a.numero_serie || '';
    document.getElementById('fIP').value       = a.ip_gerencia || '';
    document.getElementById('fPosU').value     = a.posicao_u;
    document.getElementById('fAltU').value     = a.altura_u;
    document.getElementById('fStatus').value   = a.status;
    document.getElementById('fObs').value      = a.observacoes || '';
  } else {
    document.getElementById('modalTitle').textContent = 'Novo Ativo';
    document.getElementById('assetId').value = '';
  }
  document.getElementById('assetModal').classList.add('open');
}

function closeModal() {
  document.getElementById('assetModal').classList.remove('open');
}

async function saveAsset(e) {
  e.preventDefault();
  const id     = document.getElementById('assetId').value;
  const action = id ? 'update_asset' : 'add_asset';
  const data   = Object.fromEntries(new FormData(e.target).entries());

  try {
    const res  = await fetch(`api.php?action=${action}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data)
    });
    const json = await res.json();
    if (json.success) {
      showToast('Ativo salvo com sucesso!', 'success');
      closeModal();
      setTimeout(() => location.reload(), 800);
    } else {
      showToast(json.message || 'Erro ao salvar.', 'error');
    }
  } catch (err) {
    showToast('Erro de comunicação: ' + err.message, 'error');
  }
}

async function deleteAsset(id, hostname) {
  if (!confirm(`Excluir ativo "${hostname}"? Esta ação não pode ser desfeita.`)) return;
  try {
    const res  = await fetch('api.php?action=delete_asset', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id })
    });
    const json = await res.json();
    if (json.success) {
      showToast('Ativo excluído.', 'success');
      const row = document.getElementById('row-' + id);
      if (row) row.remove();
      updateCount();
    } else {
      showToast(json.message || 'Erro ao excluir.', 'error');
    }
  } catch (err) {
    showToast('Erro de comunicação: ' + err.message, 'error');
  }
}

function showToast(msg, type = 'info') {
  const c = document.getElementById('toastContainer');
  const t = document.createElement('div');
  t.className = `toast toast-${type}`;
  t.textContent = msg;
  c.appendChild(t);
  setTimeout(() => t.remove(), 4000);
}

document.getElementById('assetModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeModal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

// Inicializa contador e, se edit_id veio por GET, abre o modal
document.addEventListener('DOMContentLoaded', () => {
  updateCount();
  <?php if ($edit_ativo): ?>
  openModal(<?= json_encode($edit_ativo, JSON_HEX_QUOT | JSON_HEX_TAG) ?>);
  <?php endif; ?>
});
</script>
</body>
</html>
