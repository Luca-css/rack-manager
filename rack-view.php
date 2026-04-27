<?php
/**
 * rack-view.php — Visualização visual de um rack (diagrama de slots)
 */
require_once __DIR__ . '/db.php';

$rack_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error   = null;
$rack    = null;
$ativos  = [];

if ($rack_id <= 0) {
    header('Location: racks.php');
    exit;
}

try {
    $rack = dbQueryOne("SELECT * FROM racks WHERE id = ?", [$rack_id]);
    if (!$rack) {
        $error = "Rack não encontrado (ID: {$rack_id}).";
    } else {
        $ativos = dbQuery(
            "SELECT * FROM ativos WHERE rack_id = ? ORDER BY posicao_u",
            [$rack_id]
        );
    }
} catch (PDOException $e) {
    $error = 'Erro de banco de dados: ' . htmlspecialchars($e->getMessage());
}

/**
 * Constrói mapa de slots: array[U] => ativo|null
 * Equipamentos maiores que 1U preenchem múltiplos slots.
 */
function buildSlotMap(array $ativos, int $capacidade): array {
    $slots = [];
    for ($u = 1; $u <= $capacidade; $u++) {
        $slots[$u] = null;
    }
    foreach ($ativos as $a) {
        $start  = (int)$a['posicao_u'];
        $height = (int)$a['altura_u'];
        for ($u = $start; $u < $start + $height && $u <= $capacidade; $u++) {
            if ($slots[$u] === null) {
                $slots[$u] = ['ativo' => $a, 'is_top' => ($u === $start), 'height' => $height];
            }
        }
    }
    return $slots;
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

$slots    = $rack ? buildSlotMap($ativos, (int)$rack['capacidade_u']) : [];
$ocupados = array_filter($ativos, fn($a) => $a['status'] !== 'descomissionado');
$slots_ocupados = array_sum(array_column($ocupados, 'altura_u'));
$slots_livres   = ($rack ? (int)$rack['capacidade_u'] : 0) - $slots_ocupados;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $rack ? htmlspecialchars($rack['nome']) : 'Rack View' ?> — Rack Manager</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .rack-view-grid {
      display: grid;
      grid-template-columns: 420px 1fr;
      gap: 2rem;
      align-items: start;
    }
    @media (max-width:900px) { .rack-view-grid { grid-template-columns:1fr; } }

    .rack-diagram {
      position: sticky;
      top: 76px;
    }
    .slot-row {
      display: grid;
      grid-template-columns: 36px 1fr;
      border-bottom: 1px solid #071422;
    }
    .slot-u-label {
      background: #030d1c;
      color: #2a4060;
      font-size: 0.68rem;
      font-family: var(--font-mono);
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 22px;
      border-right: 1px solid #0d2540;
      user-select: none;
    }
    .slot-equipment {
      min-height: 22px;
      display: flex;
      align-items: center;
      padding: 0 8px;
      overflow: hidden;
      font-size: 0.75rem;
      font-family: var(--font-mono);
      cursor: default;
      transition: filter 0.15s;
    }
    .slot-equipment:hover { filter: brightness(1.3); }
    .slot-equipment.empty        { background:#06111f; color:#1a3050; }
    .slot-equipment.servidor     { background:#0d2035; color:#58a6ff; border-left:3px solid #1668e0; }
    .slot-equipment.switch       { background:#1a2d0a; color:#56d364; border-left:3px solid #238636; }
    .slot-equipment.pdu          { background:#2d1a0a; color:#e3b341; border-left:3px solid #b7770d; }
    .slot-equipment.patch_panel  { background:#2d0a2d; color:#bc8cff; border-left:3px solid #8957e5; }
    .slot-equipment.firewall     { background:#2d0a0a; color:#ff7b72; border-left:3px solid #da3633; }
    .slot-equipment.storage      { background:#0a2d2d; color:#39c5cf; border-left:3px solid #1b7c83; }
    .slot-equipment.kvm          { background:#1e1a2d; color:#a371f7; border-left:3px solid #6e40c9; }
    .slot-equipment.outro        { background:#1a1a1a; color:#8892a4; border-left:3px solid #444; }

    .slot-equipment .slot-hostname { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; flex:1; }
    .slot-equipment .slot-ip       { font-size:0.65rem; color:inherit; opacity:0.6; margin-left:auto; white-space:nowrap; padding-left:6px; }

    .legend-grid { display:grid; grid-template-columns:1fr 1fr; gap:0.4rem; }

    .detail-panel { display:flex; flex-direction:column; gap:1rem; }
    .detail-card { background:var(--bg-card); border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.1rem; }
    .detail-table { width:100%; font-size:0.85rem; }
    .detail-table tr td:first-child { color:var(--text-muted); width:140px; padding:4px 0; }
    .detail-table tr td:last-child  { color:var(--text-bright); font-family:var(--font-mono); }

    .selected-ativo { border-color: var(--border-accent) !important; box-shadow: 0 0 14px var(--accent-glow); }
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
    <li><a href="cables.php"><span>Cabos</span></a></li>
  </ul>
  <div class="navbar-right"><?= date('d/m/Y H:i') ?></div>
</nav>

<div class="page-wrapper">
<div class="container">

  <?php if ($error): ?>
  <div style="background:rgba(248,81,73,.15);border:1px solid var(--danger);border-radius:var(--radius);padding:1rem;color:#ff7b72;"><?= $error ?></div>
  <?php elseif ($rack): ?>

  <div class="page-header">
    <div>
      <h1>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/></svg>
        <?= htmlspecialchars($rack['nome']) ?>
      </h1>
      <span style="color:var(--text-muted);font-size:0.85rem;"><?= htmlspecialchars($rack['localizacao']) ?></span>
    </div>
    <div class="flex gap-1 items-center">
      <a href="racks.php" class="btn btn-secondary btn-sm">← Voltar</a>
      <a href="assets.php?rack_id=<?= $rack_id ?>" class="btn btn-primary btn-sm">Gerenciar Ativos</a>
    </div>
  </div>

  <!-- Summary -->
  <div class="cards-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.5rem;">
    <div class="card stat-card">
      <span class="stat-value"><?= (int)$rack['capacidade_u'] ?>U</span>
      <div class="stat-label">Capacidade</div>
    </div>
    <div class="card stat-card">
      <span class="stat-value"><?= $slots_ocupados ?>U</span>
      <div class="stat-label">Ocupados</div>
    </div>
    <div class="card stat-card">
      <span class="stat-value" style="color:#56d364"><?= $slots_livres ?>U</span>
      <div class="stat-label">Livres</div>
    </div>
    <div class="card stat-card">
      <span class="stat-value"><?= count($ativos) ?></span>
      <div class="stat-label">Equipamentos</div>
    </div>
  </div>

  <div class="rack-view-grid">

    <!-- DIAGRAMA DO RACK -->
    <div class="rack-diagram">
      <div class="card" style="padding:0;overflow:hidden;">
        <div style="background:var(--bg-secondary);padding:0.75rem 1rem;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
          <span style="font-weight:700;color:var(--accent);font-family:var(--font-mono);"><?= htmlspecialchars($rack['nome']) ?></span>
          <span style="font-size:0.78rem;color:var(--text-muted)"><?= (int)$rack['capacidade_u'] ?>U · <?= htmlspecialchars($rack['sala']) ?></span>
        </div>

        <div id="rackDiagram">
          <?php for ($u = 1; $u <= (int)$rack['capacidade_u']; $u++):
            $slot = $slots[$u] ?? null;
            if ($slot && !$slot['is_top']) continue; // continuação de equip. multi-U: não renderiza de novo
            $uLabel = str_pad($u, 2, '0', STR_PAD_LEFT);
          ?>
          <div class="slot-row" id="slot-<?= $u ?>"
               style="<?= $slot && $slot['height'] > 1 ? 'grid-row: span ' . $slot['height'] . ';' : '' ?>">
            <div class="slot-u-label"><?= $uLabel ?></div>
            <?php if ($slot): $a = $slot['ativo']; $cls = str_replace('-','_',$a['tipo']); ?>
            <div class="slot-equipment <?= htmlspecialchars($a['tipo']) ?>"
                 style="min-height:<?= $slot['height'] * 22 ?>px"
                 onclick="selectAtivo(<?= htmlspecialchars(json_encode($a)) ?>)"
                 title="<?= htmlspecialchars($a['hostname']) ?> — U<?= $a['posicao_u'] ?>+<?= $a['altura_u'] ?>">
              <span class="slot-hostname"><?= htmlspecialchars($a['hostname']) ?></span>
              <?php if ($a['ip_gerencia']): ?>
              <span class="slot-ip"><?= htmlspecialchars($a['ip_gerencia']) ?></span>
              <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="slot-equipment empty"></div>
            <?php endif; ?>
          </div>
          <?php endfor; ?>
        </div>

        <!-- Legenda -->
        <div style="padding:0.75rem 1rem;border-top:1px solid var(--border);background:var(--bg-secondary);">
          <div class="legend-grid">
            <?php foreach (['servidor'=>'#58a6ff','switch'=>'#56d364','pdu'=>'#e3b341',
                            'patch_panel'=>'#bc8cff','firewall'=>'#ff7b72','storage'=>'#39c5cf',
                            'kvm'=>'#a371f7'] as $tipo => $cor): ?>
            <div style="display:flex;align-items:center;gap:5px;font-size:0.72rem;color:var(--text-muted);">
              <span style="width:10px;height:10px;border-radius:2px;background:<?= $cor ?>;opacity:0.8;"></span>
              <?= ucfirst(str_replace('_',' ',$tipo)) ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- PAINEL DE DETALHES -->
    <div class="detail-panel">
      <!-- Detalhes do rack -->
      <div class="detail-card">
        <h3 style="margin-bottom:.75rem;color:var(--accent);">Informações do Rack</h3>
        <table class="detail-table">
          <tr><td>Nome</td><td><?= htmlspecialchars($rack['nome']) ?></td></tr>
          <tr><td>Localização</td><td><?= htmlspecialchars($rack['localizacao']) ?></td></tr>
          <tr><td>Sala</td><td><?= htmlspecialchars($rack['sala']) ?></td></tr>
          <tr><td>Fila / Posição</td><td><?= htmlspecialchars($rack['fila']) ?> / <?= htmlspecialchars($rack['posicao']) ?></td></tr>
          <tr><td>Capacidade</td><td><?= (int)$rack['capacidade_u'] ?>U</td></tr>
          <?php if ($rack['descricao']): ?>
          <tr><td>Descrição</td><td><?= htmlspecialchars($rack['descricao']) ?></td></tr>
          <?php endif; ?>
        </table>
      </div>

      <!-- Detalhes do ativo selecionado -->
      <div class="detail-card selected-ativo" id="ativoDetail" style="display:none;">
        <h3 style="margin-bottom:.75rem;color:var(--accent);" id="ativoDetailTitle">—</h3>
        <table class="detail-table" id="ativoDetailTable"></table>
        <div class="flex gap-1 mt-2" id="ativoDetailActions"></div>
      </div>

      <!-- Lista de ativos no rack -->
      <div class="detail-card">
        <h3 style="margin-bottom:.75rem;">Equipamentos neste Rack</h3>
        <?php if (empty($ativos)): ?>
        <p style="color:var(--text-muted);font-size:0.85rem;">Nenhum equipamento cadastrado neste rack.</p>
        <?php else: ?>
        <table class="data-table">
          <thead>
            <tr>
              <th>U</th>
              <th>Hostname</th>
              <th>Tipo</th>
              <th>IP</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ativos as $a): ?>
            <tr style="cursor:pointer;" onclick="selectAtivo(<?= htmlspecialchars(json_encode($a)) ?>)">
              <td class="col-mono" style="color:var(--text-muted);"><?= $a['posicao_u'] ?>–<?= (int)$a['posicao_u']+(int)$a['altura_u']-1 ?></td>
              <td><?= htmlspecialchars($a['hostname']) ?></td>
              <td><?= badgeTipo($a['tipo']) ?></td>
              <td class="col-mono" style="font-size:0.8rem;"><?= htmlspecialchars($a['ip_gerencia'] ?: '—') ?></td>
              <td><?= badgeStatus($a['status']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>

    </div><!-- /detail-panel -->
  </div><!-- /rack-view-grid -->

  <?php endif; ?>
</div>
</div>

<script>
function selectAtivo(a) {
  const panel = document.getElementById('ativoDetail');
  panel.style.display = '';
  document.getElementById('ativoDetailTitle').textContent = a.hostname;

  const fields = [
    ['Tipo',        a.tipo.replace('_',' ')],
    ['Fabricante',  a.fabricante || '—'],
    ['Modelo',      a.modelo || '—'],
    ['Nº Série',    a.numero_serie || '—'],
    ['Posição',     `U${a.posicao_u} + ${a.altura_u}U`],
    ['IP Gerência', a.ip_gerencia || '—'],
    ['Status',      a.status],
    ['Observações', a.observacoes || '—'],
  ];

  const tbody = document.getElementById('ativoDetailTable');
  tbody.innerHTML = fields.map(([l,v]) =>
    `<tr><td>${l}</td><td>${v}</td></tr>`
  ).join('');

  document.getElementById('ativoDetailActions').innerHTML = `
    <a href="assets.php?edit=${a.id}" class="btn btn-secondary btn-sm">✏️ Editar</a>
    <a href="assets.php?rack_id=<?= $rack_id ?>" class="btn btn-primary btn-sm">Ver todos os ativos</a>
  `;

  // Scroll suave para o slot no diagrama
  const slotEl = document.getElementById('slot-' + a.posicao_u);
  if (slotEl) slotEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>
</body>
</html>
