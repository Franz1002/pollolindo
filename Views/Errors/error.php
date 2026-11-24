<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Página no encontrada · Chicken Lindo</title>
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/fonts.css'); ?>">
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/tokens.css'); ?>">
  <style>
    body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: var(--carbon); color: var(--hueso); font-family: var(--font-body); }
    .error { text-align: center; padding: 32px; }
    .error .codigo { font-family: var(--font-mono); font-size: 0.8rem; letter-spacing: 0.08em; color: var(--brasa-viva); }
    .error h1 { font-family: var(--font-display); font-size: 1.8rem; margin: 8px 0 12px; }
    .error p { color: var(--hueso-tenue); margin: 0 0 24px; }
    .error a { display: inline-block; padding: 10px 22px; border-radius: var(--radius); background: var(--brasa); color: var(--hueso); font-weight: 600; text-decoration: none; }
    .error a:hover { background: var(--brasa-viva); }
  </style>
</head>
<body>
  <main class="error">
    <div class="codigo">ERROR 404</div>
    <h1>Esta página no existe</h1>
    <p>Revisa la dirección o vuelve al inicio.</p>
    <a href="<?= base_url(); ?>/inicio">Volver al inicio</a>
  </main>
</body>
</html>
