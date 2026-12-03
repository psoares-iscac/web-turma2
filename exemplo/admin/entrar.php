<?php
// Aragem Admin · entrar.php · Passo 1 de 2
// Email + palavra-passe. Se estiverem certos, ainda NÃO entra:
// gera um código, guarda-o na sessão e passa para verificar.php.

require __DIR__ . '/config.php';
require __DIR__ . '/inc/sessao.php';

// Já tem sessão iniciada? Vai diretamente para o painel (index.php).
if (!empty($_SESSION['admin'])) {
    header('Location: ' . ADMIN_URL); // o painel é o index.php
    exit;
}

$email = '';
$erro  = '';

// Aviso deixado por outra página (ex.: código expirado). Mostra-se uma vez e apaga-se.
$aviso = $_SESSION['aviso'] ?? '';
unset($_SESSION['aviso']);
if (isset($_GET['saiu'])) {
    $aviso = 'Sessão terminada.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $passe = $_POST['palavra_passe'] ?? ''; // a palavra-passe não leva trim

    if ($email === '' || $passe === '') {
        $erro = 'Preencha o email e a palavra-passe.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Indique um email válido.';
    } elseif (strtolower($email) !== ADMIN_EMAIL || !password_verify($passe, ADMIN_PASSE)) {
        // Mensagem igual para os dois casos: não revela se o email existe.
        $erro = 'Email ou palavra-passe incorretos.';
    } else {
        // Credenciais certas: gerar o código e "enviar o SMS".
        $_SESSION['pendente'] = [
            'codigo'     => (string) random_int(100000, 999999),
            'expira'     => time() + CODIGO_VALIDADE,
            'tentativas' => CODIGO_TENTATIVAS,
        ];
        header('Location: verificar.php');
        exit;
    }
} else {
    // Abrir esta página (GET) recomeça o processo: anula um código pendente.
    unset($_SESSION['pendente']);
}
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Entrar · Aragem Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="<?= ADMIN_URL ?>css/output.css">
</head>
<body class="bg-fundo text-texto font-texto antialiased min-h-screen flex flex-col">

  <header class="bg-escuro text-white">
    <div class="mx-auto max-w-6xl px-4 py-4 flex items-baseline gap-2">
      <span class="font-titulo text-2xl font-bold tracking-tight">Aragem</span>
      <span class="text-xs uppercase tracking-widest text-slate-400">administração</span>
    </div>
  </header>

  <main class="flex-1 px-4 py-12 flex items-start justify-center">
    <div class="w-full max-w-sm flex flex-col gap-6">

      <div class="text-center">
        <h1 class="font-titulo text-3xl font-bold tracking-tight">Administração</h1>
        <p class="text-slate-500 mt-1">Acesso reservado</p>
      </div>

      <?php if ($aviso !== ''): ?>
        <p class="rounded border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-800" role="status">
          <?= htmlspecialchars($aviso) ?>
        </p>
      <?php endif; ?>

      <form action="entrar.php" method="post" class="rounded-lg border border-slate-200 bg-white p-6 flex flex-col gap-4">

        <div class="flex flex-col gap-1">
          <label for="email" class="text-sm font-medium">Email</label>
          <input type="email" id="email" name="email" required autocomplete="username"
                 value="<?= htmlspecialchars($email) ?>"
                 class="rounded border border-slate-300 px-3 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
        </div>

        <div class="flex flex-col gap-1">
          <label for="palavra_passe" class="text-sm font-medium">Palavra-passe</label>
          <input type="password" id="palavra_passe" name="palavra_passe" required autocomplete="current-password"
                 class="rounded border border-slate-300 px-3 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-foco">
        </div>

        <?php if ($erro !== ''): ?>
          <p class="rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
            <?= htmlspecialchars($erro) ?>
          </p>
        <?php endif; ?>

        <button type="submit" class="rounded bg-marca px-4 py-2 font-medium text-white hover:bg-marca-escura focus:outline-none focus-visible:ring-2 focus-visible:ring-foco focus-visible:ring-offset-2">
          Continuar
        </button>
      </form>

    </div>
  </main>

</body>
</html>
