<?php
/**
 * racks.php — Listagem de racks em cards
 */
require_once __DIR__ . '/db.php';

$error = null;
$racks = [];

try {
    $racks = dbQuery("
        SELECT r.*,
               COUNT(a.id)                                               AS total_ativos,
               COALESCE(SUM(CASE WHEN a.status != 'descomissionado' THEN a.altura_u ELSE 0 END), 0) AS slots_ocupados,
               ROUND(COALESCE(SUM(CASE WHEN a.status != 'descomissionado' THEN a.altura_u ELSE 0 END),0) / r.capacidade_u * 100, 1) AS ocupacao_pct
        FROM racks r
        LEFT JOIN ativos a ON a.rack_id = r.id
        GROUP BY r.id
        ORDER BY r.sala, r.fila, r.posicao, r.nome
    ");
} catch (PDOException $e) {
    $error = 'Erro ao consultar racks: ' . htmlspecialchars($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Racks — Rack Manager</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .racks-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.25rem; }
    .rack-card-actions { display: flex; gap: 0.5rem; margin-top: auto; }
    .rack-stats { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0.5rem; text-align:center; margin: 0.75rem 0; }
    .rack-stat-val { font-size: 1.3rem; font-weight: 700; color: var(--accent); }
    .rack-stat-lbl { font-size: 0.72rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; }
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
    <li><a href="racks.php" class="active"><span>Racks</span></a></li>
    <li><a href="assets.php"><span>Ativos</span></a></li>
    <li><a href="cables.php"><span>Cabos</span></a></li>
  </ul>
  <div class="navbar-right"><?= date('d/m/Y H:i') ?></div>
</nav>

<div class="page-wrapper">
<div class="container">

  <div class="page-header">
    <h1>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
      Racks
    </h1>
    <button class="btn btn-primary" onclick="openAddRackModal()">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      Novo Rack
    </button>
  </div>

  <?php if ($error): ?>
  <div style="background:rgba(248,81,73,.15);border:1px solid var(--danger);border-radius:var(--radius);padding:1rem;color:#ff7b72;margin-bottom:1.5rem;"><?= $error ?></div>
  <?php endif; ?>

  <?php if (empty($racks)): ?>
  <div class="empty-state">
    <div class="empty-state-icon">🗄️</div>
    <p>Nenhum rack cadastrado ainda.</p>
    <button class="btn btn-primary mt-2" onclick="openAddRackModal()">Cadastrar primeiro rack</button>
  </div>

  <?php else: ?>
  <div class="filter-bar">
    <input type="text" class="search-input" id="searchRacks" placeholder="Filtrar racks..." oninput="filterRacks()">
    <select class="form-control" id="filterSala" onchange="filterRacks()" style="width:auto;">
      <option value="">Todas as salas</option>
      <?php
        $salas = array_unique(array_column($racks, 'sala'));
        foreach ($salas as $sala):
      ?>
      <option value="<?= htmlspecialchars($sala) ?>"><?= htmlspecialchars($sala) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="racks-grid" id="racksGrid">
    <?php foreach ($racks as $rack):
      $pct = (float)$rack['ocupacao_pct'];
      $fillClass = $pct >= 85 ? 'danger' : ($pct >= 65 ? 'warning' : '');
      $slots_livres = (int)$rack['capacidade_u'] - (int)$rack['slots_ocupados'];
    ?>
    <div class="rack-card" data-nome="<?= strtolower(htmlspecialchars($rack['nome'])) ?>" data-sala="<?= htmlspecialchars($rack['sala']) ?>">
      <div>
        <div class="rack-card-title">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/></svg>
          <?= htmlspecialchars($rack['nome']) ?>
        </div>
        <div class="rack-card-meta mt-1">
          <span>📍 <?= htmlspecialchars($rack['localizacao']) ?></span>
          <span style="margin-top:.25rem;">Sala: <strong style="color:var(--text-bright)"><?= htmlspecialchars($rack['sala']) ?></strong> &nbsp;·&nbsp; Fila: <strong style="color:var(--text-bright)"><?= htmlspecialchars($rack['fila']) ?></strong> &nbsp;·&nbsp; Pos: <strong style="color:var(--text-bright)"><?= htmlspecialchars($rack['posicao']) ?></strong></span>
        </div>
      </div>

      <div class="rack-stats">
        <div><div class="rack-stat-val"><?= (int)$rack['capacidade_u'] ?>U</div><div class="rack-stat-lbl">Capacidade</div></div>
        <div><div class="rack-stat-val" style="color:<?= $fillClass === 'danger' ? 'var(--danger)' : ($fillClass === 'warning' ? '#e3b341' : 'var(--accent)') ?>"><?= (int)$rack['slots_ocupados'] ?>U</div><div class="rack-stat-lbl">Ocupados</div></div>
        <div><div class="rack-stat-val" style="color:#56d364"><?= $slots_livres ?>U</div><div class="rack-stat-lbl">Livres</div></div>
      </div>

      <div>
        <div class="progress-bar-wrap">
          <div class="progress-bar-fill <?= $fillClass ?>" style="width:<?= min($pct,100) ?>%"></div>
        </div>
        <div class="progress-label">
          <span><?= (int)$rack['total_ativos'] ?> ativo(s)</span>
          <span><?= $pct ?>% ocupado</span>
        </div>
      </div>

      <?php if ($rack['descricao']): ?>
      <p style="font-size:0.82rem;color:var(--text-muted);border-top:1px solid var(--border);padding-top:0.6rem;"><?= htmlspecialchars($rack['descricao']) ?></p>
      <?php endif; ?>

      <div class="rack-card-actions">
        <a href="rack-view.php?id=<?= $rack['id'] ?>" class="btn btn-primary btn-sm" style="flex:1;justify-content:center;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          Ver Rack
        </a>
        <a href="assets.php?rack_id=<?= $rack['id'] ?>" class="btn btn-secondary btn-sm">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
          Ativos
        </a>
        <button class="btn btn-secondary btn-sm btn-icon" onclick="editRack(<?= htmlspecialchars(json_encode($rack)) ?>)" title="Editar">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
        </button>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

</div>
</div>

<!-- MODAL ADD/EDIT RACK -->
<div class="modal-overlay" id="rackModal">
  <div class="modal">
    <div class="modal-header">
      <h2 id="rackModalTitle">Novo Rack</h2>
      <button class="btn btn-secondary btn-sm btn-icon" onclick="closeRackModal()">✕</button>
    </div>
    <form id="rackForm" onsubmit="saveRack(event)">
      <input type="hidden" id="rackId" name="id" value="">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group col-span-2">
            <label>Nome do Rack *</label>
            <input type="text" class="form-control" id="rackNome" name="nome" placeholder="RACK-A01" required>
          </div>
          <div class="form-group">
            <label>Sala *</label>
            <input type="text" class="form-control" id="rackSala" name="sala" placeholder="Sala A" required>
          </div>
          <div class="form-group">
            <label>Fila</label>
            <input type="text" class="form-control" id="rackFila" name="fila" placeholder="Fila 1">
          </div>
          <div class="form-group">
            <label>Posição</label>
            <input type="text" class="form-control" id="rackPosicao" name="posicao" placeholder="Pos 1">
          </div>
          <div class="form-group">
            <label>Capacidade (U) *</label>
            <input type="number" class="form-control" id="rackCapacidade" name="capacidade_u" min="1" max="99" value="42" required>
          </div>
          <div class="form-group col-span-2">
            <label>Localização / Endereço</label>
            <input type="text" class="form-control" id="rackLocalizacao" name="localizacao" placeholder="DC São Paulo — Sala A, Fila 1">
          </div>
          <div class="form-group col-span-2">
            <label>Descrição</label>
            <textarea class="form-control" id="rackDescricao" name="descricao" rows="2" placeholder="Observações sobre este rack"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeRackModal()">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="rackSubmitBtn">Salvar Rack</button>
      </div>
    </form>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
function filterRacks() {
  const search = document.getElementById('searchRacks').value.toLowerCase();
  const sala   = document.getElementById('filterSala').value;
  document.querySelectorAll('#racksGrid .rack-card').forEach(card => {
    const matchNome = card.dataset.nome.includes(search);
    const matchSala = !sala || card.dataset.sala === sala;
    card.style.display = (matchNome && matchSala) ? '' : 'none';
  });
}

function openAddRackModal() {
  document.getElementById('rackModalTitle').textContent = 'Novo Rack';
  document.getElementById('rackForm').reset();
  document.getElementById('rackId').value = '';
  document.getElementById('rackCapacidade').value = 42;
  document.getElementById('rackModal').classList.add('open');
}

function editRack(rack) {
  document.getElementById('rackModalTitle').textContent = 'Editar Rack';
  document.getElementById('rackId').value         = rack.id;
  document.getElementById('rackNome').value        = rack.nome;
  document.getElementById('rackSala').value        = rack.sala;
  document.getElementById('rackFila').value        = rack.fila;
  document.getElementById('rackPosicao').value     = rack.posicao;
  document.getElementById('rackCapacidade').value  = rack.capacidade_u;
  document.getElementById('rackLocalizacao').value = rack.localizacao;
  document.getElementById('rackDescricao').value   = rack.descricao || '';
  document.getElementById('rackModal').classList.add('open');
}

function closeRackModal() {
  document.getElementById('rackModal').classList.remove('open');
}

async function saveRack(e) {
  e.preventDefault();
  const id = document.getElementById('rackId').value;
  const action = id ? 'update_rack' : 'add_rack';
  const data = Object.fromEntries(new FormData(e.target).entries());

  try {
    const res = await fetch(`api.php?action=${action}`, {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify(data)
    });
    const json = await res.json();
    if (json.success) {
      showToast('Rack salvo com sucesso!', 'success');
      closeRackModal();
      setTimeout(() => location.reload(), 800);
    } else {
      showToast(json.message || 'Erro ao salvar rack.', 'error');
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

document.getElementById('rackModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeRackModal();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeRackModal();
});
</script>
</body>
</html>
