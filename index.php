<?php
/**
 * index.php — Dashboard principal do Rack Manager
 */
require_once __DIR__ . '/db.php';

$error = null;
$stats = [];
$ultimos_ativos = [];

try {
    $stats = dbQueryOne("
        SELECT
            (SELECT COUNT(*) FROM racks)   AS total_racks,
            (SELECT COUNT(*) FROM ativos WHERE status != 'descomissionado') AS total_ativos,
            (SELECT COUNT(*) FROM ativos WHERE status = 'ativo')            AS total_ativos_ok,
            (SELECT COUNT(*) FROM ativos WHERE status = 'manutencao')       AS total_manutencao,
            (SELECT COUNT(*) FROM ativos WHERE status = 'descomissionado')  AS total_descomissionado,
            (SELECT COALESCE(SUM(altura_u),0) FROM ativos WHERE status != 'descomissionado') AS slots_ocupados,
            (SELECT COALESCE(SUM(capacidade_u),0) FROM racks) AS slots_totais
    ");
    $stats['slots_livres'] = (int)$stats['slots_totais'] - (int)$stats['slots_ocupados'];
    $stats['ocupacao_pct'] = $stats['slots_totais'] > 0
        ? round($stats['slots_ocupados'] / $stats['slots_totais'] * 100, 1)
        : 0;

    $ultimos_ativos = dbQuery("
        SELECT a.id, a.hostname, a.tipo, a.status, a.ip_gerencia, a.criado_em, r.nome AS rack_nome
        FROM ativos a JOIN racks r ON r.id = a.rack_id
        ORDER BY a.criado_em DESC LIMIT 8
    ");

    $racks = dbQuery("
        SELECT r.id, r.nome, r.sala,
               COALESCE(SUM(a.altura_u), 0) AS ocupado,
               r.capacidade_u,
               ROUND(COALESCE(SUM(a.altura_u),0) / r.capacidade_u * 100, 1) AS pct
        FROM racks r
        LEFT JOIN ativos a ON a.rack_id = r.id AND a.status != 'descomissionado'
        GROUP BY r.id ORDER BY r.nome
    ");
} catch (PDOException $e) {
    $error = 'Erro ao conectar ao banco de dados: ' . htmlspecialchars($e->getMessage());
}

function badgeTipo(string $tipo): string {
    $map = ['servidor'=>'servidor','switch'=>'switch','pdu'=>'pdu','patch_panel'=>'patch-panel',
            'firewall'=>'firewall','storage'=>'storage','kvm'=>'kvm','outro'=>'outro'];
    $cls = $map[$tipo] ?? 'outro';
    return "<span class=\"badge badge-{$cls}\">" . htmlspecialchars(str_replace('_',' ',$tipo)) . "</span>";
}

function badgeStatus(string $s): string {
    return "<span class=\"badge badge-{$s}\">" . htmlspecialchars(str_replace('_',' ',$s)) . "</span>";
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard — Rack Manager</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>

<nav class="navbar">
  <div class="navbar-brand">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
    Rack Manager
  </div>
  <ul class="navbar-links">
    <li><a href="index.php"  class="active"><span>Dashboard</span></a></li>
    <li><a href="racks.php"><span>Racks</span></a></li>
    <li><a href="assets.php"><span>Ativos</span></a></li>
    <li><a href="cables.php"><span>Cabos</span></a></li>
  </ul>
  <div class="navbar-right"><?= date('d/m/Y H:i') ?></div>
</nav>

<div class="page-wrapper">
<div class="container">

  <?php if ($error): ?>
  <div style="background:rgba(248,81,73,.15);border:1px solid var(--danger);border-radius:var(--radius);padding:1rem 1.25rem;color:#ff7b72;margin-bottom:1.5rem;">
    <strong>Erro:</strong> <?= $error ?>
  </div>
  <?php endif; ?>

  <div class="page-header">
    <h1>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      Dashboard
    </h1>
    <span style="color:var(--text-muted);font-size:0.85rem;">Visão geral do datacenter</span>
  </div>

  <!-- Stat Cards -->
  <div class="cards-grid">
    <div class="card stat-card">
      <div class="stat-icon">🗄️</div>
      <span class="stat-value"><?= (int)($stats['total_racks'] ?? 0) ?></span>
      <div class="stat-label">Racks Ativos</div>
    </div>
    <div class="card stat-card">
      <div class="stat-icon">💻</div>
      <span class="stat-value"><?= (int)($stats['total_ativos'] ?? 0) ?></span>
      <div class="stat-label">Ativos no Ar</div>
    </div>
    <div class="card stat-card">
      <div class="stat-icon">📊</div>
      <span class="stat-value" style="color:<?= ($stats['ocupacao_pct'] ?? 0) > 80 ? 'var(--danger)' : (($stats['ocupacao_pct'] ?? 0) > 60 ? '#e3b341' : 'var(--accent)') ?>">
        <?= $stats['ocupacao_pct'] ?? 0 ?>%
      </span>
      <div class="stat-label">Ocupação Total</div>
    </div>
    <div class="card stat-card">
      <div class="stat-icon">🟢</div>
      <span class="stat-value" style="color:#56d364"><?= (int)($stats['slots_livres'] ?? 0) ?></span>
      <div class="stat-label">Slots Livres (U)</div>
    </div>
    <div class="card stat-card">
      <div class="stat-icon">🔧</div>
      <span class="stat-value" style="color:#e3b341"><?= (int)($stats['total_manutencao'] ?? 0) ?></span>
      <div class="stat-label">Em Manutenção</div>
    </div>
    <div class="card stat-card">
      <div class="stat-icon">⬛</div>
      <span class="stat-value" style="color:var(--text-muted)"><?= (int)($stats['total_descomissionado'] ?? 0) ?></span>
      <div class="stat-label">Descomissionados</div>
    </div>
  </div>

  <!-- Ocupação por rack -->
  <?php if (!empty($racks)): ?>
  <p class="section-title">Ocupação por Rack</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem;margin-bottom:1.75rem;">
    <?php foreach ($racks as $r):
      $pct = (float)$r['pct'];
      $fillClass = $pct >= 85 ? 'danger' : ($pct >= 65 ? 'warning' : '');
    ?>
    <div class="card" style="padding:1rem;">
      <div class="flex items-center justify-between mb-1">
        <a href="rack-view.php?id=<?= $r['id'] ?>" style="font-weight:700;color:var(--accent);"><?= htmlspecialchars($r['nome']) ?></a>
        <span style="font-size:0.8rem;color:var(--text-muted)"><?= htmlspecialchars($r['sala']) ?></span>
      </div>
      <div class="progress-bar-wrap mt-1">
        <div class="progress-bar-fill <?= $fillClass ?>" style="width:<?= min($pct,100) ?>%"></div>
      </div>
      <div class="progress-label">
        <span><?= (int)$r['ocupado'] ?>U ocupados</span>
        <span><?= $pct ?>%</span>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Últimos ativos -->
  <?php if (!empty($ultimos_ativos)): ?>
  <p class="section-title">Últimos Ativos Inseridos</p>
  <div class="table-wrapper">
    <table class="data-table">
      <thead>
        <tr>
          <th>Hostname</th>
          <th>Tipo</th>
          <th>Rack</th>
          <th>IP Gerência</th>
          <th>Status</th>
          <th>Inserido em</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($ultimos_ativos as $a): ?>
        <tr>
          <td><a href="assets.php?highlight=<?= $a['id'] ?>"><?= htmlspecialchars($a['hostname']) ?></a></td>
          <td><?= badgeTipo($a['tipo']) ?></td>
          <td><a href="rack-view.php?id=<?= urlencode($a['rack_nome']) ?>"><?= htmlspecialchars($a['rack_nome']) ?></a></td>
          <td class="col-mono"><?= htmlspecialchars($a['ip_gerencia'] ?: '—') ?></td>
          <td><?= badgeStatus($a['status']) ?></td>
          <td style="color:var(--text-muted);font-size:0.82rem;"><?= date('d/m/Y H:i', strtotime($a['criado_em'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

</div><!-- /container -->
</div><!-- /page-wrapper -->

</body>
</html>
