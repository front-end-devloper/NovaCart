<?php
declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

date_default_timezone_set('UTC');

const USERS_FILE = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'users.json';
const ORDERS_FILE = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'orders.json';

$products = [
    101 => [
        'id' => 101,
        'name' => 'AeroLite Sneakers',
        'category' => 'Shoes',
        'price' => 89.00,
        'description' => 'Breathable running sneakers for daily wear.',
        'badge' => 'Best Seller',
    ],
    102 => [
        'id' => 102,
        'name' => 'Urban Classic Hoodie',
        'category' => 'Apparel',
        'price' => 54.50,
        'description' => 'Soft fleece hoodie with relaxed fit.',
        'badge' => 'New',
    ],
    103 => [
        'id' => 103,
        'name' => 'Summit Trail Backpack',
        'category' => 'Accessories',
        'price' => 74.25,
        'description' => 'Water-resistant backpack with laptop sleeve.',
        'badge' => 'Popular',
    ],
    104 => [
        'id' => 104,
        'name' => 'NeoWave Smart Watch',
        'category' => 'Electronics',
        'price' => 129.99,
        'description' => 'Heart tracking, GPS, and 5-day battery life.',
        'badge' => 'Limited',
    ],
    105 => [
        'id' => 105,
        'name' => 'Nimbus Wireless Earbuds',
        'category' => 'Electronics',
        'price' => 69.95,
        'description' => 'Noise isolation and low-latency mode.',
        'badge' => 'Best Seller',
    ],
    106 => [
        'id' => 106,
        'name' => 'Studio Denim Jacket',
        'category' => 'Apparel',
        'price' => 92.00,
        'description' => 'Classic cut denim jacket with stretch comfort.',
        'badge' => 'New',
    ],
];

if (!is_dir(__DIR__ . DIRECTORY_SEPARATOR . 'data')) {
    mkdir(__DIR__ . DIRECTORY_SEPARATOR . 'data', 0775, true);
}

if (!file_exists(USERS_FILE)) {
    write_json_file(USERS_FILE, []);
}
if (!file_exists(ORDERS_FILE)) {
    write_json_file(ORDERS_FILE, []);
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$users = read_json_file(USERS_FILE);
$orders = read_json_file(ORDERS_FILE);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        flash('error', 'Invalid request token. Please retry.');
        redirect_home();
    }

    if ($action === 'register') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (strlen($name) < 2) {
            flash('error', 'Name must be at least 2 characters.');
            redirect_home();
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please use a valid email address.');
            redirect_home();
        }
        if (strlen($password) < 8) {
            flash('error', 'Password must be at least 8 characters.');
            redirect_home();
        }
        if ($password !== $confirm) {
            flash('error', 'Password confirmation does not match.');
            redirect_home();
        }
        if (isset($users[$email])) {
            flash('error', 'An account with this email already exists.');
            redirect_home();
        }

        $users[$email] = [
            'id' => 'usr_' . bin2hex(random_bytes(6)),
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => gmdate('c'),
        ];

        if (!write_json_file(USERS_FILE, $users)) {
            flash('error', 'Unable to create account right now.');
            redirect_home();
        }

        session_regenerate_id(true);
        $_SESSION['user_email'] = $email;

        flash('success', 'Account created. You are now signed in.');
        redirect_home();
    }

    if ($action === 'login') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (!isset($users[$email]) || !password_verify($password, (string) $users[$email]['password_hash'])) {
            flash('error', 'Invalid email or password.');
            redirect_home();
        }

        session_regenerate_id(true);
        $_SESSION['user_email'] = $email;

        flash('success', 'Welcome back, ' . $users[$email]['name'] . '.');
        redirect_home();
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'] ?? false, $params['httponly'] ?? true);
        }
        session_destroy();
        session_start();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['cart'] = [];
        flash('success', 'Signed out successfully.');
        redirect_home();
    }

    if ($action === 'add_to_cart') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $qty = max(1, min(10, (int) ($_POST['qty'] ?? 1)));

        if (!isset($products[$productId])) {
            flash('error', 'That product does not exist.');
            redirect_home();
        }

        if (!is_logged_in($users)) {
            flash('error', 'Sign in to add items to cart.');
            redirect_home();
        }

        $currentQty = (int) ($_SESSION['cart'][$productId] ?? 0);
        $_SESSION['cart'][$productId] = min(99, $currentQty + $qty);

        flash('success', $products[$productId]['name'] . ' added to your cart.');
        redirect_home();
    }

    if ($action === 'update_cart') {
        if (!is_logged_in($users)) {
            flash('error', 'Sign in to manage your cart.');
            redirect_home();
        }

        $quantities = $_POST['qty'] ?? [];
        if (!is_array($quantities)) {
            flash('error', 'Invalid cart update request.');
            redirect_home();
        }

        foreach ($quantities as $productId => $qtyValue) {
            $productId = (int) $productId;
            if (!isset($products[$productId])) {
                continue;
            }

            $qty = (int) $qtyValue;
            if ($qty <= 0) {
                unset($_SESSION['cart'][$productId]);
                continue;
            }

            $_SESSION['cart'][$productId] = min(99, $qty);
        }

        flash('success', 'Cart updated.');
        redirect_home();
    }

    if ($action === 'checkout') {
        if (!is_logged_in($users)) {
            flash('error', 'Please sign in before checkout.');
            redirect_home();
        }

        [$items, $subtotal] = build_cart_details($_SESSION['cart'], $products);
        if (count($items) === 0) {
            flash('error', 'Your cart is empty.');
            redirect_home();
        }

        $email = (string) $_SESSION['user_email'];

        $orders[] = [
            'id' => 'ord_' . bin2hex(random_bytes(6)),
            'user_email' => $email,
            'items' => $items,
            'subtotal' => round($subtotal, 2),
            'placed_at' => gmdate('c'),
        ];

        if (!write_json_file(ORDERS_FILE, $orders)) {
            flash('error', 'Checkout failed. Please try again.');
            redirect_home();
        }

        $_SESSION['cart'] = [];
        flash('success', 'Order placed successfully.');
        redirect_home();
    }

    flash('error', 'Unsupported action.');
    redirect_home();
}

$flashMessages = consume_flash();
$currentUser = current_user($users);
[$cartItems, $subtotal] = build_cart_details($_SESSION['cart'], $products);
$cartCount = 0;
foreach ($_SESSION['cart'] as $qty) {
    $cartCount += (int) $qty;
}

$userOrders = [];
if ($currentUser !== null) {
    foreach (array_reverse($orders) as $order) {
        if (($order['user_email'] ?? '') === $currentUser['email']) {
            $userOrders[] = $order;
        }
        if (count($userOrders) >= 5) {
            break;
        }
    }
}

$categories = [];
foreach ($products as $product) {
    $categories[$product['category']] = true;
}
$categories = array_keys($categories);
sort($categories);

function read_json_file(string $path): array
{
    if (!file_exists($path)) {
        return [];
    }

    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function write_json_file(string $path, array $data): bool
{
    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return false;
    }

    $tmpPath = $path . '.tmp';
    if (file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
        return false;
    }

    return rename($tmpPath, $path);
}

function build_cart_details(array $cart, array $products): array
{
    $items = [];
    $subtotal = 0.0;

    foreach ($cart as $productId => $qty) {
        $productId = (int) $productId;
        $qty = (int) $qty;
        if ($qty <= 0 || !isset($products[$productId])) {
            continue;
        }

        $product = $products[$productId];
        $lineTotal = $product['price'] * $qty;
        $subtotal += $lineTotal;

        $items[] = [
            'product_id' => $productId,
            'name' => $product['name'],
            'unit_price' => $product['price'],
            'qty' => $qty,
            'line_total' => round($lineTotal, 2),
        ];
    }

    return [$items, round($subtotal, 2)];
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    $_SESSION['flash'] = [];
    return is_array($messages) ? $messages : [];
}

function is_logged_in(array $users): bool
{
    $email = $_SESSION['user_email'] ?? '';
    return is_string($email) && isset($users[$email]);
}

function current_user(array $users): ?array
{
    $email = $_SESSION['user_email'] ?? '';
    if (!is_string($email) || !isset($users[$email])) {
        return null;
    }
    return $users[$email];
}

function redirect_home(): void
{
    header('Location: index.php');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NovaCart - E-commerce with Login</title>
    <link rel="stylesheet" href="index.css">
</head>
<body>
<header class="site-header">
    <div class="container nav-row">
        <a href="index.php" class="brand">NovaCart</a>
        <nav class="nav-links">
            <a href="#shop">Shop</a>
            <a href="#cart">Cart <span class="pill"><?php echo $cartCount; ?></span></a>
            <?php if ($currentUser !== null): ?>
                <a href="#account">Account</a>
            <?php else: ?>
                <a href="#auth">Login</a>
            <?php endif; ?>
        </nav>
        <div class="auth-actions">
            <?php if ($currentUser !== null): ?>
                <span class="welcome">Hi, <?php echo e((string) $currentUser['name']); ?></span>
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-secondary">Logout</button>
                </form>
            <?php else: ?>
                <a class="btn btn-secondary" href="#auth">Sign in</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <section class="hero container">
        <div>
            <p class="eyebrow">Modern Essentials</p>
            <h1>Build Your Cart Fast</h1>
            <p class="hero-copy">A complete PHP login + e-commerce starter with secure authentication, cart management, and checkout flow.</p>
            <a href="#shop" class="btn">Start Shopping</a>
        </div>
        <aside class="hero-card">
            <h2>Why this setup?</h2>
            <ul>
                <li>Password hashing with <code>password_hash</code></li>
                <li>Session-based authentication</li>
                <li>CSRF protection on all forms</li>
                <li>Simple JSON storage for users and orders</li>
            </ul>
        </aside>
    </section>

    <section class="container alerts">
        <?php foreach ($flashMessages as $msg): ?>
            <?php $type = ($msg['type'] ?? 'success') === 'error' ? 'error' : 'success'; ?>
            <div class="alert <?php echo $type; ?>"><?php echo e((string) ($msg['message'] ?? '')); ?></div>
        <?php endforeach; ?>
    </section>

    <?php if ($currentUser === null): ?>
    <section id="auth" class="container auth-section">
        <div class="auth-tabs" role="tablist" aria-label="Auth forms">
            <button class="tab-btn active" data-tab="login" type="button">Login</button>
            <button class="tab-btn" data-tab="register" type="button">Register</button>
        </div>

        <div class="auth-panels">
            <form method="post" class="auth-form" data-panel="login">
                <h2>Welcome back</h2>
                <label>Email
                    <input type="email" name="email" required>
                </label>
                <label>Password
                    <input type="password" name="password" minlength="8" required>
                </label>
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="login">
                <button type="submit" class="btn">Login</button>
            </form>

            <form method="post" class="auth-form hidden" data-panel="register">
                <h2>Create account</h2>
                <label>Full name
                    <input type="text" name="name" minlength="2" required>
                </label>
                <label>Email
                    <input type="email" name="email" required>
                </label>
                <label>Password
                    <input type="password" name="password" minlength="8" required>
                </label>
                <label>Confirm password
                    <input type="password" name="password_confirm" minlength="8" required>
                </label>
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="register">
                <button type="submit" class="btn">Create account</button>
            </form>
        </div>
    </section>
    <?php endif; ?>

    <section id="shop" class="container shop">
        <div class="section-head">
            <h2>Featured Products</h2>
            <div class="filters">
                <input id="searchInput" type="search" placeholder="Search products..." aria-label="Search products">
                <select id="categoryFilter" aria-label="Filter by category">
                    <option value="all">All categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo e($cat); ?>"><?php echo e($cat); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="productGrid" class="grid">
            <?php foreach ($products as $product): ?>
                <article class="card" data-name="<?php echo e(strtolower($product['name'])); ?>" data-category="<?php echo e($product['category']); ?>">
                    <span class="badge"><?php echo e($product['badge']); ?></span>
                    <h3><?php echo e($product['name']); ?></h3>
                    <p class="category"><?php echo e($product['category']); ?></p>
                    <p class="description"><?php echo e($product['description']); ?></p>
                    <p class="price">$<?php echo number_format((float) $product['price'], 2); ?></p>

                    <form method="post" class="add-cart-form">
                        <input type="number" name="qty" value="1" min="1" max="10" aria-label="Quantity">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="action" value="add_to_cart">
                        <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                        <button type="submit" class="btn">Add to cart</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="cart" class="container cart-section">
        <h2>Your Cart</h2>
        <?php if (count($cartItems) === 0): ?>
            <p class="muted">Your cart is empty.</p>
        <?php else: ?>
            <form method="post">
                <div class="cart-table-wrap">
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Unit price</th>
                                <th>Quantity</th>
                                <th>Line total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cartItems as $item): ?>
                                <tr>
                                    <td><?php echo e((string) $item['name']); ?></td>
                                    <td>$<?php echo number_format((float) $item['unit_price'], 2); ?></td>
                                    <td>
                                        <input type="number" name="qty[<?php echo (int) $item['product_id']; ?>]" value="<?php echo (int) $item['qty']; ?>" min="0" max="99">
                                    </td>
                                    <td>$<?php echo number_format((float) $item['line_total'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cart-summary">
                    <p>Subtotal: <strong>$<?php echo number_format($subtotal, 2); ?></strong></p>
                    <div class="cart-actions">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <button type="submit" name="action" value="update_cart" class="btn btn-secondary">Update Cart</button>
                        <button type="submit" name="action" value="checkout" class="btn">Checkout</button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <?php if ($currentUser !== null): ?>
    <section id="account" class="container account-section">
        <h2>Account</h2>
        <p><strong>Name:</strong> <?php echo e((string) $currentUser['name']); ?></p>
        <p><strong>Email:</strong> <?php echo e((string) $currentUser['email']); ?></p>

        <h3>Recent Orders</h3>
        <?php if (count($userOrders) === 0): ?>
            <p class="muted">No orders yet.</p>
        <?php else: ?>
            <div class="orders">
                <?php foreach ($userOrders as $order): ?>
                    <article class="order-card">
                        <p><strong>Order ID:</strong> <?php echo e((string) $order['id']); ?></p>
                        <p><strong>Placed:</strong> <?php echo e((string) $order['placed_at']); ?></p>
                        <p><strong>Total:</strong> $<?php echo number_format((float) ($order['subtotal'] ?? 0), 2); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>

<footer class="site-footer">
    <div class="container footer-row">
        <p>&copy; <span id="year"></span> NovaCart. All rights reserved.</p>
    </div>
</footer>

<script src="index.js"></script>
</body>
</html>
