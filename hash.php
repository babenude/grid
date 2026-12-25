<?php // Naya hash banane ke liye. Kaam hone ke baad hosting se delete kar dein.
$v = $_POST['v'] ?? ''; ?>
<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
<form method="post"><input type="password" name="v" placeholder="Username ya password" required> <button>Hash banayein</button></form>
<?php if ($v !== '') echo '<p style="word-break:break-all">' . htmlspecialchars(password_hash($v, PASSWORD_BCRYPT)) . '</p>'; ?>
