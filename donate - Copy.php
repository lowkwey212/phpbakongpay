<?php
session_start();

class DonationSystem {
    private $bakong_key = "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJkYXRhIjp7ImlkIjoiOTcwYjZmYjczNmI3NDhkYyJ9LCJpYXQiOjE3NTU3NzkwOTgsImV4cCI6MTc2MzU1NTA5OH0.jUyzQ6sg0W-7vg9J_8GJ5Jv74Bc-LLRc59lUMuqIugs";
    private $my_account = "lyhour_sao@trmc";
    private $api_url = "https://bakong.apsara.fun/v1/check_transaction_by_md5";
    
    public function generateQRCode($data) {
        $qr_data = urlencode($data);
        return "https://api.qrserver.com/v1/create-qr-code/?size=300x300&format=png&margin=10&data=" . $qr_data;
    }
    
    public function createBakongQRString($amount, $user_id) {
        $qr_data = [
            'type' => 'bakong',
            'account' => $this->my_account,
            'merchant' => 'Donate Admin',
            'city' => 'Phnom Penh',
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => 'USD',
            'store_label' => 'Store topup',
            'phone_number' => '086882608',
            'bill_number' => $user_id,
            'terminal_label' => 'terminal1',
            'static' => true,
            'timestamp' => time()
        ];
        
        return json_encode($qr_data);
    }
    
    public function generateMD5Hash($user_id, $amount) {
        return md5($user_id . '_' . $amount . '_' . time() . '_' . $this->my_account);
    }
    
    public function checkBakongTransaction($md5_hash) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->api_url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['md5' => $md5_hash]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->bakong_key
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($http_code == 200) {
            return json_decode($response, true);
        }
        
        return ['success' => false, 'error' => $error];
    }
    
    public function processDonation($amount) {
        $user_id = uniqid('donate_');
        
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Invalid amount'];
        }
        
        $qr_data = $this->createBakongQRString($amount, $user_id);
        $qr_image_url = $this->generateQRCode($qr_data);
        $md5_hash = $this->generateMD5Hash($user_id, $amount);
        
        return [
            'success' => true,
            'user_id' => $user_id,
            'qr_image_url' => $qr_image_url,
            'md5_hash' => $md5_hash,
            'amount' => $amount,
            'qr_data' => $qr_data
        ];
    }
}

$donationSystem = new DonationSystem();

// Handle AJAX requests
if ($_POST['action'] == 'generate_qr') {
    header('Content-Type: application/json');
    $amount = floatval($_POST['amount']);
    $result = $donationSystem->processDonation($amount);
    
    if ($result['success']) {
        $_SESSION['donation_data'] = [
            'amount' => $result['amount'],
            'user_id' => $result['user_id'],
            'md5_hash' => $result['md5_hash'],
            'qr_image_url' => $result['qr_image_url'],
            'timestamp' => time()
        ];
    }
    
    echo json_encode($result);
    exit;
}

if ($_POST['action'] == 'check_transaction') {
    header('Content-Type: application/json');
    
    if (!isset($_SESSION['donation_data'])) {
        echo json_encode(['success' => false, 'message' => 'No active donation session']);
        exit;
    }
    
    $md5_hash = $_SESSION['donation_data']['md5_hash'];
    $result = $donationSystem->checkBakongTransaction($md5_hash);
    
    if ($result['success'] && !empty($result['data'])) {
        $transaction = $result['data'][0];
        $response = [
            'success' => true,
            'paid' => true,
            'transaction' => $transaction,
            'message' => "Thank you for your donation of $" . $_SESSION['donation_data']['amount']
        ];
        unset($_SESSION['donation_data']);
    } else {
        // Demo mode - simulate random successful payments (remove in production)
        $demo_mode = true;
        if ($demo_mode && rand(1, 10) == 5) { // 10% chance for demo
            $response = [
                'success' => true,
                'paid' => true,
                'demo' => true,
                'message' => "Thank you for your donation of $" . $_SESSION['donation_data']['amount'] . " (Demo)"
            ];
            unset($_SESSION['donation_data']);
        } else {
            $response = [
                'success' => true,
                'paid' => false,
                'message' => 'Waiting for payment...'
            ];
        }
    }
    
    echo json_encode($response);
    exit;
}

if ($_POST['action'] == 'reset_session') {
    unset($_SESSION['donation_data']);
    echo json_encode(['success' => true]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bakong KHQR Donation System</title>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        :root {
            --primary: #667eea;
            --primary-dark: #5a6fd8;
            --secondary: #764ba2;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
            --light: #f8f9fa;
            --dark: #343a40;
            --gray: #6c757d;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            line-height: 1.6;
        }
        
        .container {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            max-width: 500px;
            width: 100%;
            text-align: center;
            animation: fadeIn 0.5s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 2rem;
        }
        
        h1 {
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 2.2rem;
            font-weight: 700;
        }
        
        .subtitle {
            color: var(--gray);
            margin-bottom: 30px;
            font-size: 1.1rem;
        }
        
        .form-group {
            margin-bottom: 25px;
            text-align: left;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 1rem;
        }
        
        .input-group {
            display: flex;
            align-items: center;
            border: 2px solid #e1e5e9;
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .input-group:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .currency {
            background: var(--light);
            padding: 15px 20px;
            font-weight: 600;
            color: var(--dark);
            border-right: 2px solid #e1e5e9;
            min-width: 60px;
        }
        
        input[type="number"] {
            flex: 1;
            border: none;
            padding: 15px 20px;
            font-size: 1.1rem;
            outline: none;
            background: white;
        }
        
        input[type="number"]::placeholder {
            color: #adb5bd;
        }
        
        .btn {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            padding: 16px 32px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.1rem;
            font-weight: 600;
            transition: all 0.3s ease;
            width: 100%;
            margin: 5px 0;
            position: relative;
            overflow: hidden;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .btn:disabled {
            background: var(--gray);
            transform: none;
            box-shadow: none;
            cursor: not-allowed;
        }
        
        .btn-loading::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            border: 2px solid transparent;
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            right: 20px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .btn-secondary {
            background: var(--gray);
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-success {
            background: var(--success);
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        #qr-section {
            margin: 30px 0;
            padding: 25px;
            border: 2px dashed #dee2e6;
            border-radius: 15px;
            background: var(--light);
            animation: slideUp 0.5s ease-out;
        }
        
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        #qr-container {
            margin: 20px 0;
            position: relative;
        }
        
        #qr-image {
            max-width: 280px;
            border: 1px solid #dee2e6;
            border-radius: 12px;
            padding: 15px;
            background: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        
        #qr-image:hover {
            transform: scale(1.02);
        }
        
        .payment-info {
            background: #e8f4fd;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
            text-align: left;
            border-left: 4px solid var(--info);
        }
        
        .payment-info h3 {
            color: var(--info);
            margin-bottom: 15px;
            font-size: 1.2rem;
        }
        
        .payment-info ol {
            padding-left: 20px;
        }
        
        .payment-info li {
            margin-bottom: 8px;
            color: var(--dark);
        }
        
        .hidden {
            display: none;
        }
        
        .status-container {
            margin: 20px 0;
        }
        
        .status-message {
            padding: 15px;
            border-radius: 10px;
            margin: 10px 0;
            font-weight: 600;
            text-align: center;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.8; }
            100% { opacity: 1; }
        }
        
        .status-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .status-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .status-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .transaction-details {
            background: white;
            padding: 15px;
            border-radius: 10px;
            margin: 15px 0;
            border: 1px solid #dee2e6;
            text-align: left;
        }
        
        .transaction-details h4 {
            color: var(--dark);
            margin-bottom: 10px;
        }
        
        .transaction-details p {
            margin: 5px 0;
            color: var(--gray);
        }
        
        .demo-notice {
            background: #fff3cd;
            color: #856404;
            padding: 10px;
            border-radius: 8px;
            margin: 10px 0;
            font-size: 0.9rem;
            text-align: center;
            border: 1px solid #ffeaa7;
        }
        
        @media (max-width: 480px) {
            .container {
                padding: 25px 20px;
                margin: 10px;
            }
            
            h1 {
                font-size: 1.8rem;
            }
            
            #qr-image {
                max-width: 220px;
            }
            
            .btn {
                padding: 14px 20px;
                font-size: 1rem;
            }
        }
        
        .fade-out {
            animation: fadeOut 0.5s ease-out forwards;
        }
        
        @keyframes fadeOut {
            from { opacity: 1; transform: translateY(0); }
            to { opacity: 0; transform: translateY(-20px); }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">💝</div>
        <h1>Support Our Mission</h1>
        <p class="subtitle">Secure donations via Bakong KHQR</p>
        
        <!-- Donation Form -->
        <div id="donation-form">
            <div class="form-group">
                <label for="amount">Donation Amount (USD)</label>
                <div class="input-group">
                    <span class="currency">$</span>
                    <input type="number" id="amount" name="amount" min="1" step="0.01" 
                           placeholder="Enter amount" required autofocus>
                </div>
            </div>
            <button class="btn" onclick="generateQR()" id="generate-btn">
                Generate QR Code
            </button>
        </div>

        <!-- QR Section -->
        <div id="qr-section" class="hidden">
            <h3>Scan to Donate</h3>
            <div class="demo-notice">
                💡 Demo Mode: Payment will be randomly confirmed for testing
            </div>
            <div id="qr-container">
                <!-- QR code will be displayed here -->
            </div>
            
            <div class="payment-info">
                <h3>📱 How to Pay:</h3>
                <ol>
                    <li>Open your <strong>Bakong app</strong></li>
                    <li>Tap on <strong>"Scan QR Code"</strong></li>
                    <li>Point your camera at the QR code</li>
                    <li>Verify payment details</li>
                    <li>Confirm the transaction</li>
                </ol>
            </div>
            
            <div id="status-container"></div>
            
            <button class="btn" onclick="checkPayment()" id="check-btn">
                🔄 Check Payment Status
            </button>
            <button class="btn btn-secondary" onclick="resetForm()">
                🆕 New Donation
            </button>
        </div>
    </div>

    <script>
        let checkInterval;
        let currentUserID = '';

        function generateQR() {
            const amount = $('#amount').val();
            const generateBtn = $('#generate-btn');
            
            if (!amount || amount <= 0) {
                Swal.fire({
                    icon: 'error',
                    title: 'Invalid Amount',
                    text: 'Please enter a valid donation amount (minimum $1)',
                    confirmButtonColor: '#667eea',
                    confirmButtonText: 'OK'
                });
                return;
            }

            // Show loading state
            generateBtn.addClass('btn-loading').prop('disabled', true);
            
            $.post('donate.php', {
                action: 'generate_qr',
                amount: amount
            }, function(response) {
                generateBtn.removeClass('btn-loading').prop('disabled', false);
                
                if (response.success) {
                    currentUserID = response.user_id;
                    
                    // Display QR code with animation
                    $('#qr-container').html(`
                        <img src="${response.qr_image_url}" alt="Bakong QR Code" id="qr-image">
                        <div style="margin-top: 15px; font-size: 0.9rem; color: #666;">
                            <strong>Transaction ID:</strong> ${response.user_id}
                        </div>
                    `);
                    
                    // Show QR section with animation
                    $('#donation-form').addClass('fade-out');
                    setTimeout(() => {
                        $('#donation-form').addClass('hidden').removeClass('fade-out');
                        $('#qr-section').removeClass('hidden');
                    }, 500);
                    
                    // Start automatic payment checking
                    checkInterval = setInterval(checkPayment, 3000);
                    
                    // Show success message
                    Swal.fire({
                        icon: 'success',
                        title: 'QR Code Ready!',
                        html: `
                            <p>QR code generated for <strong>$${amount}</strong></p>
                            <p>Scan with your Bakong app to complete the donation</p>
                        `,
                        confirmButtonColor: '#667eea',
                        confirmButtonText: 'Got it!'
                    });
                    
                    // Update status
                    updateStatus('Waiting for payment...', 'info');
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Generation Failed',
                        text: response.message || 'Failed to generate QR code',
                        confirmButtonColor: '#667eea'
                    });
                }
            }, 'json').fail(function(xhr, status, error) {
                generateBtn.removeClass('btn-loading').prop('disabled', false);
                Swal.fire({
                    icon: 'error',
                    title: 'Network Error',
                    text: 'Failed to connect to server. Please check your connection.',
                    confirmButtonColor: '#667eea'
                });
            });
        }

        function checkPayment() {
            const checkBtn = $('#check-btn');
            checkBtn.addClass('btn-loading').prop('disabled', true);
            
            $.post('donate.php', {
                action: 'check_transaction'
            }, function(response) {
                checkBtn.removeClass('btn-loading').prop('disabled', false);
                
                if (response.success) {
                    if (response.paid) {
                        // Payment successful
                        clearInterval(checkInterval);
                        
                        if (response.demo) {
                            updateStatus('Demo payment received! Thank you!', 'success');
                        } else {
                            updateStatus(response.message, 'success');
                        }
                        
                        // Show transaction details if available
                        if (response.transaction) {
                            showTransactionDetails(response.transaction);
                        }
                        
                        // Show success alert
                        Swal.fire({
                            icon: 'success',
                            title: 'Payment Successful!',
                            html: `
                                <div style="text-align: left;">
                                    <p><strong>Amount:</strong> $${response.transaction?.amount || $('#amount').val()}</p>
                                    <p><strong>Status:</strong> Completed</p>
                                    <p><strong>Time:</strong> ${new Date().toLocaleString()}</p>
                                </div>
                            `,
                            confirmButtonColor: '#28a745',
                            confirmButtonText: 'Thank You!'
                        });
                        
                        // Auto reset after 5 seconds
                        setTimeout(resetForm, 5000);
                    } else {
                        // Still waiting for payment
                        updateStatus(response.message, 'warning');
                    }
                } else {
                    updateStatus(response.message || 'Error checking payment', 'error');
                }
            }, 'json').fail(function() {
                checkBtn.removeClass('btn-loading').prop('disabled', false);
                updateStatus('Network error. Please try again.', 'error');
            });
        }

        function updateStatus(message, type) {
            const statusContainer = $('#status-container');
            const typeClass = `status-${type}`;
            
            statusContainer.html(`
                <div class="status-message ${typeClass}">
                    ${message}
                </div>
            `);
        }

        function showTransactionDetails(transaction) {
            const statusContainer = $('#status-container');
            statusContainer.append(`
                <div class="transaction-details">
                    <h4>Transaction Details:</h4>
                    <p><strong>Amount:</strong> $${transaction.amount || 'N/A'}</p>
                    <p><strong>Currency:</strong> ${transaction.currency || 'USD'}</p>
                    <p><strong>Status:</strong> ${transaction.status || 'Completed'}</p>
                    <p><strong>Transaction ID:</strong> ${transaction.id || 'N/A'}</p>
                </div>
            `);
        }

        function resetForm() {
            clearInterval(checkInterval);
            
            // Reset session on server
            $.post('donate.php', { action: 'reset_session' });
            
            // Hide QR section and show form
            $('#qr-section').addClass('fade-out');
            setTimeout(() => {
                $('#qr-section').addClass('hidden').removeClass('fade-out');
                $('#donation-form').removeClass('hidden');
                $('#status-container').empty();
                $('#amount').val('').focus();
                currentUserID = '';
            }, 500);
        }

        // Enter key support
        $('#amount').keypress(function(e) {
            if (e.which == 13) {
                generateQR();
            }
        });

        // Input validation
        $('#amount').on('input', function() {
            const value = $(this).val();
            if (value < 0) {
                $(this).val('');
            }
            if (value > 10000) { // Limit to $10,000
                $(this).val(10000);
                Swal.fire({
                    icon: 'warning',
                    title: 'Amount Limited',
                    text: 'Maximum donation amount is $10,000',
                    confirmButtonColor: '#667eea'
                });
            }
        });

        // Auto-focus on amount input
        $(document).ready(function() {
            $('#amount').focus();
        });

        // Prevent form submission on enter
        $(document).on('keypress', function(e) {
            if (e.which == 13) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>