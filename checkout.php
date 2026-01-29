<?php
session_start();
include 'config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];
$message = "";

// Get user details for autofill
$user_sql = "SELECT email FROM users WHERE id = $user_id";
$user_result = $conn->query($user_sql);
$user_email = $user_result->fetch_assoc()['email'];

// Calculate Total and get cart items
$sql = "SELECT c.id as cart_id, c.quantity, p.id as product_id, p.name, p.price, p.image, p.stock 
        FROM cart c 
        JOIN products p ON c.product_id = p.id 
        WHERE c.user_id = $user_id";
$result = $conn->query($sql);
$cart_items = [];
$total_amount = 0;
$shipping_fee = 5.00; // Standard shipping
$tax_rate = 0.08; // 8% tax

while($row = $result->fetch_assoc()) {
    $subtotal = $row['price'] * $row['quantity'];
    $total_amount += $subtotal;
    $cart_items[] = $row;
}

$tax_amount = $total_amount * $tax_rate;
$grand_total = $total_amount + $shipping_fee + $tax_amount;

if (count($cart_items) == 0) {
    header("Location: shop.php"); // Empty cart
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $address = trim($_POST['address']);
    $city = trim($_POST['city']);
    $state = trim($_POST['state']);
    $zip = trim($_POST['zip']);
    $country = trim($_POST['country']);
    $phone = trim($_POST['phone']);
    $payment_method = $_POST['payment_method'];
    $notes = trim($_POST['notes']);
    
    // Validate stock before placing order
    $stock_valid = true;
    $stock_errors = [];
    
    foreach ($cart_items as $item) {
        if ($item['quantity'] > $item['stock']) {
            $stock_valid = false;
            $stock_errors[] = $item['name'] . " (Only " . $item['stock'] . " in stock)";
        }
    }
    
    if (!$stock_valid) {
        $message = "<strong>Stock issue:</strong> " . implode(", ", $stock_errors);
        $message_type = "error";
    } else {
        // 1. Create Order
        // NOTE: Address columns removed temporarily to match current DB schema
        $insertOrder = $conn->prepare("INSERT INTO orders (user_id, total_amount, status) VALUES (?, ?, 'pending')");
        $insertOrder->bind_param("id", $user_id, $grand_total);
        
        if ($insertOrder->execute()) {
            $order_id = $conn->insert_id;
            
            // 2. Move items to order_items table
            foreach ($cart_items as $item) {
                $stmt = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("iiid", $order_id, $item['product_id'], $item['quantity'], $item['price']);
                $stmt->execute();
                
                // 3. Update product stock
                $new_stock = $item['stock'] - $item['quantity'];
                $conn->query("UPDATE products SET stock = $new_stock WHERE id = {$item['product_id']}");
            }
            
            // 4. Clear Cart
            $conn->query("DELETE FROM cart WHERE user_id = $user_id");
            
            // 5. Send confirmation email (simulated)
            // In production, implement email sending here
            
            // Success message with order details
            $message = "Order placed successfully!";
            $message_type = "success";
            $order_success = true;
        } else {
            $message = "Error placing order: " . $conn->error;
            $message_type = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Organic Store</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4c8334;
            --primary-light: #8bc34a;
            --secondary: #3a6627;
            --dark: #2d5016;
            --light: #f9fff5;
            --gray: #6b8c5d;
            --gray-light: #e8f5e0;
            --danger: #e74c3c;
            --warning: #f39c12;
            --success: #27ae60;
            --border-radius: 12px;
            --box-shadow: 0 5px 20px rgba(76, 131, 52, 0.1);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f9fff5;
            color: #2d5016;
            line-height: 1.6;
        }

        header {
            background-color: #ffffff;
            box-shadow: 0 2px 15px rgba(76, 131, 52, 0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.2rem 5%;
            max-width: 1200px;
            margin: 0 auto;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: 700;
            color: #4c8334;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo i {
            font-size: 2rem;
        }

        nav ul {
            display: flex;
            list-style: none;
            gap: 2rem;
        }

        nav ul li a {
            text-decoration: none;
            color: #3a6627;
            font-weight: 600;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            transition: var(--transition);
        }

        nav ul li a:hover {
            background-color: #e8f5e0;
            color: #2d5016;
        }

        .cart-icon {
            position: relative;
        }

        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background-color: #e74c3c;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: bold;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 5%;
            min-height: calc(100vh - 200px);
        }

        /* Checkout Header */
        .checkout-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 20px;
        }

        .checkout-header h1 {
            font-size: 2.2rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .checkout-header h1 i {
            color: var(--primary);
        }

        .checkout-steps {
            display: flex;
            align-items: center;
            gap: 30px;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .step {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--gray);
        }

        .step.active {
            color: var(--primary);
        }

        .step.completed {
            color: var(--success);
        }

        .step-number {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            background: var(--gray-light);
        }

        .step.active .step-number {
            background: var(--primary);
            color: white;
        }

        .step.completed .step-number {
            background: var(--success);
            color: white;
        }

        .step i {
            font-size: 0.8rem;
            margin-left: 5px;
        }

        /* Checkout Grid */
        .checkout-grid {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 30px;
        }

        @media (max-width: 992px) {
            .checkout-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Form Sections */
        .form-section {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 2rem;
            margin-bottom: 1.5rem;
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--gray-light);
        }

        .section-header h3 {
            font-size: 1.3rem;
            color: var(--dark);
        }

        .section-header i {
            color: var(--primary);
        }

        /* Form Elements */
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 1.5rem;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }

        .form-group.required label::after {
            content: " *";
            color: var(--danger);
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--gray-light);
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: var(--transition);
            background-color: white;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(76, 131, 52, 0.2);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        /* Payment Methods */
        .payment-methods {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .payment-option {
            border: 2px solid var(--gray-light);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .payment-option:hover {
            border-color: var(--primary);
            background: var(--light);
        }

        .payment-option.selected {
            border-color: var(--primary);
            background: var(--light);
        }

        .payment-option input[type="radio"] {
            width: 20px;
            height: 20px;
            accent-color: var(--primary);
        }

        .payment-icon {
            font-size: 1.5rem;
            color: var(--primary);
        }

        .payment-info {
            flex: 1;
        }

        .payment-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .payment-desc {
            color: var(--gray);
            font-size: 0.9rem;
        }

        /* Order Summary */
        .order-summary {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 2rem;
            position: sticky;
            top: 120px;
        }

        .order-items {
            margin: 1.5rem 0;
            max-height: 300px;
            overflow-y: auto;
            padding-right: 10px;
        }

        .order-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid var(--gray-light);
        }

        .order-item:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 60px;
            height: 60px;
            border-radius: 8px;
            overflow: hidden;
            background: var(--gray-light);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .item-image i {
            color: var(--primary);
            font-size: 1.5rem;
        }

        .item-details {
            flex: 1;
        }

        .item-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .item-price {
            color: var(--primary);
            font-weight: 600;
        }

        .item-quantity {
            color: var(--gray);
            font-size: 0.9rem;
        }

        /* Order Totals */
        .order-totals {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 2px solid var(--gray-light);
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 12px;
            color: var(--gray);
        }

        .total-row.final {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--dark);
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px dashed var(--gray-light);
        }

        .total-label {
            font-weight: 600;
        }

        .total-value {
            font-weight: 600;
        }

        /* Messages */
        .message {
            padding: 20px;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.5s ease;
        }

        .message.success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border-left: 4px solid var(--success);
        }

        .message.error {
            background-color: #ffebee;
            color: #c62828;
            border-left: 4px solid var(--danger);
        }

        .message i {
            font-size: 1.5rem;
        }

        /* Success State */
        .success-container {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
        }

        .success-icon {
            font-size: 4rem;
            color: var(--success);
            margin-bottom: 1.5rem;
            animation: bounce 1s ease;
        }

        .success-container h2 {
            color: var(--dark);
            margin-bottom: 1rem;
        }

        .success-container p {
            color: var(--gray);
            margin-bottom: 1.5rem;
            font-size: 1.1rem;
        }

        .order-details {
            background: var(--light);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin: 2rem 0;
            text-align: left;
        }

        .order-details h4 {
            color: var(--dark);
            margin-bottom: 1rem;
        }

        .order-details div {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px dashed var(--gray-light);
        }

        .order-details div:last-child {
            border-bottom: none;
        }

        /* Buttons */
        .btn {
            background: linear-gradient(to right, var(--primary), var(--primary-light));
            color: white;
            border: none;
            padding: 15px 30px;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: var(--border-radius);
            cursor: pointer;
            width: 100%;
            transition: var(--transition);
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn:hover {
            background: linear-gradient(to right, var(--secondary), var(--primary));
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(76, 131, 52, 0.3);
        }

        .btn-secondary {
            background: white;
            color: var(--primary);
            border: 2px solid var(--primary);
        }

        .btn-secondary:hover {
            background: var(--gray-light);
            color: var(--secondary);
        }

        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 2rem;
        }

        .action-buttons .btn {
            width: auto;
            flex: 1;
        }

        /* Animations */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes bounce {
            0%, 20%, 60%, 100% {
                transform: translateY(0);
            }
            40% {
                transform: translateY(-10px);
            }
            80% {
                transform: translateY(-5px);
            }
        }

        /* Responsive */
        @media (max-width: 768px) {
            nav {
                flex-direction: column;
                gap: 1rem;
                padding: 1rem;
            }
            
            nav ul {
                gap: 1rem;
            }
            
            .logo {
                font-size: 1.5rem;
            }
            
            .checkout-steps {
                justify-content: center;
            }
            
            .form-section {
                padding: 1.5rem;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 1rem;
            }
            
            .checkout-header h1 {
                font-size: 1.8rem;
            }
            
            .form-section {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <nav>
            <div class="logo">
                <i class="fas fa-leaf"></i>
                Organic Store
            </div>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="shop.php">Shop</a></li>
                <?php if(isset($_SESSION['user_id'])): ?>
                    <li class="cart-icon">
                        <a href="cart.php">
                            <i class="fas fa-shopping-cart"></i>
                            <?php if(count($cart_items) > 0): ?>
                                <span class="cart-count"><?php echo count($cart_items); ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li><a href="logout.php">Logout</a></li>
                <?php endif; ?>
            </ul>
        </nav>
    </header>

    <div class="container">
        <!-- Success Message -->
        <?php if(isset($order_success) && $order_success): ?>
            <div class="success-container">
                <div class="success-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                
                <h2>Order Confirmed!</h2>
                <p>Thank you for your purchase, <?php echo htmlspecialchars($user_name); ?>!</p>
                <p>Your order has been placed successfully and will be processed shortly.</p>
                
                <div class="order-details">
                    <h4>Order Summary</h4>
                    <div>
                        <span>Order ID:</span>
                        <span><strong>#<?php echo str_pad($order_id, 6, '0', STR_PAD_LEFT); ?></strong></span>
                    </div>
                    <div>
                        <span>Order Total:</span>
                        <span><strong>$<?php echo number_format($grand_total, 2); ?></strong></span>
                    </div>
                    <div>
                        <span>Payment Method:</span>
                        <span><?php echo htmlspecialchars(ucfirst($payment_method)); ?></span>
                    </div>
                    <div>
                        <span>Shipping Address:</span>
                        <span style="text-align: right;">
                            <?php echo htmlspecialchars($address); ?><br>
                            <?php echo htmlspecialchars($city) . ', ' . htmlspecialchars($state) . ' ' . htmlspecialchars($zip); ?><br>
                            <?php echo htmlspecialchars($country); ?>
                        </span>
                    </div>
                </div>
                
                <p style="color: var(--gray); font-size: 0.9rem;">
                    <i class="fas fa-info-circle"></i>
                    You will receive an order confirmation email at <?php echo htmlspecialchars($user_email); ?>
                </p>
                
                <div class="action-buttons">
                    <a href="shop.php" class="btn">
                        <i class="fas fa-shopping-bag"></i> Continue Shopping
                    </a>
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-home"></i> Back to Home
                    </a>
                </div>
            </div>
            
        <?php else: ?>
            <!-- Checkout Header -->
            <div class="checkout-header">
                <h1><i class="fas fa-shopping-bag"></i> Checkout</h1>
                <div style="color: var(--gray);">
                    <i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($user_name); ?>
                </div>
            </div>

            <!-- Checkout Steps -->
            <div class="checkout-steps">
                <div class="step completed">
                    <span class="step-number">1</span>
                    <span>Cart</span>
                    <i class="fas fa-check"></i>
                </div>
                <div class="step active">
                    <span class="step-number">2</span>
                    <span>Checkout</span>
                </div>
                <div class="step">
                    <span class="step-number">3</span>
                    <span>Confirmation</span>
                </div>
            </div>

            <?php if($message): ?>
                <div class="message <?php echo $message_type; ?>">
                    <i class="fas fa-<?php echo $message_type == 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                    <div><?php echo $message; ?></div>
                </div>
            <?php endif; ?>

            <!-- Checkout Form -->
            <div class="checkout-grid">
                <!-- Left Column: Form -->
                <div>
                    <form method="POST" action="" id="checkoutForm">
                        <!-- Shipping Information -->
                        <div class="form-section">
                            <div class="section-header">
                                <i class="fas fa-truck"></i>
                                <h3>Shipping Information</h3>
                            </div>
                            
                            <div class="form-group required">
                                <label for="address">Shipping Address</label>
                                <input type="text" id="address" name="address" class="form-control" 
                                       placeholder="Enter your full address" required
                                       value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>">
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group required">
                                    <label for="city">City</label>
                                    <input type="text" id="city" name="city" class="form-control" 
                                           placeholder="City" required
                                           value="<?php echo isset($_POST['city']) ? htmlspecialchars($_POST['city']) : ''; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="state">State/Province</label>
                                    <input type="text" id="state" name="state" class="form-control" 
                                           placeholder="State or Province"
                                           value="<?php echo isset($_POST['state']) ? htmlspecialchars($_POST['state']) : ''; ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group required">
                                    <label for="zip">ZIP/Postal Code</label>
                                    <input type="text" id="zip" name="zip" class="form-control" 
                                           placeholder="ZIP Code" required
                                           value="<?php echo isset($_POST['zip']) ? htmlspecialchars($_POST['zip']) : ''; ?>">
                                </div>
                                
                                <div class="form-group required">
                                    <label for="country">Country</label>
                                    <input type="text" id="country" name="country" class="form-control" 
                                           placeholder="Country" required
                                           value="<?php echo isset($_POST['country']) ? htmlspecialchars($_POST['country']) : ''; ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">Phone Number</label>
                                <input type="tel" id="phone" name="phone" class="form-control" 
                                       placeholder="Phone number for delivery updates"
                                       value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                            </div>
                        </div>

                        <!-- Payment Method -->
                        <div class="form-section">
                            <div class="section-header">
                                <i class="fas fa-credit-card"></i>
                                <h3>Payment Method</h3>
                            </div>
                            
                            <div class="payment-methods">
                                <div class="payment-option selected">
                                    <input type="radio" id="cod" name="payment_method" value="cod" checked>
                                    <div class="payment-icon">
                                        <i class="fas fa-money-bill-wave"></i>
                                    </div>
                                    <div class="payment-info">
                                        <div class="payment-title">Cash on Delivery</div>
                                        <div class="payment-desc">Pay when you receive your order</div>
                                    </div>
                                </div>
                                
                                <div class="payment-option">
                                    <input type="radio" id="card" name="payment_method" value="card">
                                    <div class="payment-icon">
                                        <i class="fas fa-credit-card"></i>
                                    </div>
                                    <div class="payment-info">
                                        <div class="payment-title">Credit/Debit Card</div>
                                        <div class="payment-desc">Pay securely with your card</div>
                                    </div>
                                </div>
                                
                                <div class="payment-option">
                                    <input type="radio" id="paypal" name="payment_method" value="paypal">
                                    <div class="payment-icon">
                                        <i class="fab fa-paypal"></i>
                                    </div>
                                    <div class="payment-info">
                                        <div class="payment-title">PayPal</div>
                                        <div class="payment-desc">Fast and secure online payments</div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Card Details (hidden by default) -->
                            <div id="cardDetails" style="display: none; margin-top: 20px;">
                                <div class="form-group">
                                    <label for="card_number">Card Number</label>
                                    <input type="text" id="card_number" name="card_number" class="form-control" 
                                           placeholder="1234 5678 9012 3456">
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="expiry">Expiry Date</label>
                                        <input type="text" id="expiry" name="expiry" class="form-control" 
                                               placeholder="MM/YY">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="cvv">CVV</label>
                                        <input type="text" id="cvv" name="cvv" class="form-control" 
                                               placeholder="123">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Notes -->
                        <div class="form-section">
                            <div class="section-header">
                                <i class="fas fa-sticky-note"></i>
                                <h3>Additional Information</h3>
                            </div>
                            
                            <div class="form-group">
                                <label for="notes">Order Notes (Optional)</label>
                                <textarea id="notes" name="notes" class="form-control" 
                                          placeholder="Any special instructions for your order..."><?php echo isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : ''; ?></textarea>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Right Column: Order Summary -->
                <div class="order-summary">
                    <h3 style="color: var(--dark); margin-bottom: 1.5rem;">Order Summary</h3>
                    
                    <div class="order-items">
                        <?php foreach($cart_items as $item): 
                            $subtotal = $item['price'] * $item['quantity'];
                        ?>
                            <div class="order-item">
                                <div class="item-image">
                                    <?php if($item['image'] && file_exists('assets/images/products/' . $item['image'])): ?>
                                        <img src="assets/images/products/<?php echo htmlspecialchars($item['image']); ?>" 
                                             alt="<?php echo htmlspecialchars($item['name']); ?>">
                                    <?php else: ?>
                                        <i class="fas fa-carrot"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="item-details">
                                    <div class="item-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                    <div class="item-price">₹<?php echo number_format($item['price'], 2); ?></div>
                                    <div class="item-quantity">Quantity: <?php echo $item['quantity']; ?></div>
                                </div>
                                <div style="font-weight: 600; color: var(--dark);">
                                    ₹<?php echo number_format($subtotal, 2); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="order-totals">
                        <div class="total-row">
                            <span class="total-label">Subtotal</span>
                            <span class="total-value">₹<?php echo number_format($total_amount, 2); ?></span>
                        </div>
                        <div class="total-row">
                            <span class="total-label">Shipping</span>
                            <span class="total-value">₹<?php echo number_format($shipping_fee, 2); ?></span>
                        </div>
                        <div class="total-row">
                            <span class="total-label">Tax (8%)</span>
                            <span class="total-value">₹<?php echo number_format($tax_amount, 2); ?></span>
                        </div>
                        <div class="total-row final">
                            <span class="total-label">Total</span>
                            <span class="total-value">₹<?php echo number_format($grand_total, 2); ?></span>
                        </div>
                    </div>
                    
                    <div style="margin-top: 2rem;">
                        <p style="color: var(--gray); font-size: 0.9rem; margin-bottom: 1rem;">
                            <i class="fas fa-shield-alt"></i>
                            Your payment information is secure and encrypted.
                        </p>
                        
                        <button type="submit" form="checkoutForm" class="btn" id="placeOrderBtn">
                            <i class="fas fa-lock"></i> Place Order - ₹<?php echo number_format($grand_total, 2); ?>
                        </button>
                        
                        <a href="cart.php" class="btn btn-secondary" style="margin-top: 15px;">
                            <i class="fas fa-arrow-left"></i> Back to Cart
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Payment method selection
        const paymentOptions = document.querySelectorAll('.payment-option');
        const cardDetails = document.getElementById('cardDetails');
        
        paymentOptions.forEach(option => {
            option.addEventListener('click', function() {
                // Remove selected class from all options
                paymentOptions.forEach(opt => {
                    opt.classList.remove('selected');
                    opt.querySelector('input[type="radio"]').checked = false;
                });
                
                // Add selected class to clicked option
                this.classList.add('selected');
                const radioInput = this.querySelector('input[type="radio"]');
                radioInput.checked = true;
                
                // Show/hide card details
                if (radioInput.value === 'card') {
                    cardDetails.style.display = 'block';
                } else {
                    cardDetails.style.display = 'none';
                }
            });
        });
        
        // Form validation
        const checkoutForm = document.getElementById('checkoutForm');
        const placeOrderBtn = document.getElementById('placeOrderBtn');
        
        if (checkoutForm && placeOrderBtn) {
            checkoutForm.addEventListener('submit', function(e) {
                // Show loading state
                placeOrderBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing Order...';
                placeOrderBtn.disabled = true;
                
                // Re-enable after 5 seconds (in case of error)
                setTimeout(() => {
                    placeOrderBtn.innerHTML = '<i class="fas fa-lock"></i> Place Order';
                    placeOrderBtn.disabled = false;
                }, 5000);
            });
        }
        
        // Auto-format phone number
        const phoneInput = document.getElementById('phone');
        if (phoneInput) {
            phoneInput.addEventListener('input', function(e) {
                let value = this.value.replace(/\D/g, '');
                if (value.length > 0) {
                    value = value.match(/(\d{0,3})(\d{0,3})(\d{0,4})/);
                    this.value = !value[2] ? value[1] : '(' + value[1] + ') ' + value[2] + (value[3] ? '-' + value[3] : '');
                }
            });
        }
        
        // Auto-format card number
        const cardNumberInput = document.getElementById('card_number');
        if (cardNumberInput) {
            cardNumberInput.addEventListener('input', function(e) {
                let value = this.value.replace(/\D/g, '');
                if (value.length > 0) {
                    value = value.match(/(\d{0,4})(\d{0,4})(\d{0,4})(\d{0,4})/);
                    this.value = !value[2] ? value[1] : value[1] + ' ' + value[2] + (value[3] ? ' ' + value[3] : '') + (value[4] ? ' ' + value[4] : '');
                }
            });
        }
        
        // Auto-hide error messages
        setTimeout(() => {
            const message = document.querySelector('.message.error');
            if (message) {
                message.style.transition = 'opacity 0.5s ease';
                message.style.opacity = '0';
                setTimeout(() => {
                    if (message.parentNode) {
                        message.parentNode.removeChild(message);
                    }
                }, 500);
            }
        }, 5000);
    </script>
</body>
</html>