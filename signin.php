<?php
session_start();
include 'db.php';

/* If already logged in, redirect to dashboard */
if (isset($_SESSION['user_id'])) {
    header("Location: /fashions/index.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT id, password FROM users WHERE username=?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 1) {
        $stmt->bind_result($id, $hashed);
        $stmt->fetch();

        if (password_verify($password, $hashed)) {
            $_SESSION['user_id'] = $id;
            $_SESSION['username'] = $username;
            header("Location: /fashions/index.php");
            exit;
        } else {
            $error = "Invalid password";
        }
    } else {
        $error = "User not found";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sign In | TrendCart</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <style>
    :root {
      --primary: #FF6B9D;
      --secondary: #9D4EDD;
      --background: #FFFFFF;
      --card-bg: #F8FAFC;
      --text: #1E293B;
      --text-light: #64748B;
      --border: #E2E8F0;
      --shadow-lg: rgba(0, 0, 0, 0.15);
      --gradient: linear-gradient(135deg, var(--primary), var(--secondary));
      --radius: 12px;
      --radius-lg: 20px;
      --transition: all 0.3s ease;
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: 'Inter', sans-serif;
      background: var(--background);
      display: flex;
      justify-content: center;
      align-items: center;
      min-height: 100vh;
      padding: 2rem;
    }

    .auth-container {
      display: flex;
      max-width: 1000px;
      width: 100%;
      background: var(--card-bg);
      border-radius: var(--radius-lg);
      box-shadow: 0 20px 60px var(--shadow-lg);
      overflow: hidden;
      min-height: 600px;
    }

    .auth-hero {
      flex: 1;
      background: var(--gradient);
      color: white;
      padding: 3rem;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      text-align: center;
    }

    .hero-icon {
      width: 80px;
      height: 80px;
      background: rgba(255,255,255,0.2);
      border-radius: 20px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 2rem;
      margin-bottom: 2rem;
    }

    .hero-title {
      font-family: 'Playfair Display', serif;
      font-size: 2.5rem;
      font-weight: 700;
      margin-bottom: 1rem;
    }

    .hero-subtitle {
      font-size: 1.1rem;
      opacity: 0.9;
      max-width: 300px;
      line-height: 1.6;
    }

    .auth-form-section {
      flex: 1;
      padding: 3rem;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .form-header {
      text-align: center;
      margin-bottom: 2.5rem;
    }

    .form-logo {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.75rem;
      margin-bottom: 1rem;
    }

    .logo-icon {
      width: 40px;
      height: 40px;
      background: var(--gradient);
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
    }

    .logo-text {
      font-family: 'Playfair Display', serif;
      font-size: 1.75rem;
      font-weight: 800;
      background: var(--gradient);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }

    .form-title {
      font-family: 'Playfair Display', serif;
      font-size: 2rem;
      margin-bottom: .5rem;
    }

    .form-subtitle {
      color: var(--text-light);
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    .form-input {
      width: 100%;
      padding: 1rem 1.5rem;
      border-radius: var(--radius);
      border: 1px solid var(--border);
      font-size: 1rem;
    }

    .btn-group {
      display: flex;
      gap: 1rem;
    }

    .btn {
      flex: 1;
      padding: 1rem;
      border-radius: var(--radius);
      border: none;
      font-weight: 600;
      cursor: pointer;
    }

    .btn-primary {
      background: var(--gradient);
      color: white;
    }

    .btn-secondary {
      background: white;
      border: 1px solid var(--border);
      color: var(--text);
      text-decoration: none;
      text-align: center;
      line-height: 2.3rem;
    }

    .form-footer {
      text-align: center;
      margin-top: 2rem;
    }

    .error {
      color: red;
      text-align: center;
      margin-bottom: 1rem;
    }
  </style>
</head>
<body>

<div class="auth-container">
  <div class="auth-hero">
    <div class="hero-icon"><i class="fas fa-user-circle"></i></div>
    <h1 class="hero-title">Welcome Back!</h1>
    <p class="hero-subtitle">Sign in to access your digital wardrobe and personalized outfit suggestions.</p>
  </div>

  <div class="auth-form-section">
    <div class="form-header">
      <div class="form-logo">
        <div class="logo-icon"><i class="fas fa-star"></i></div>
        <div class="logo-text">TrendCart</div>
      </div>
      <h2 class="form-title">Sign In</h2>
      <p class="form-subtitle">Enter your credentials to continue</p>
    </div>

    <?php if ($error): ?>
      <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <div class="form-group">
        <input type="text" name="username" class="form-input" placeholder="Username" required>
      </div>
      <div class="form-group">
        <input type="password" name="password" class="form-input" placeholder="Password" required>
      </div>
      <div class="btn-group">
        <button type="submit" class="btn btn-primary">
          <i class="fas fa-sign-in-alt"></i> Sign In
        </button>
        <a href="signup.html" class="btn btn-secondary">
          <i class="fas fa-user-plus"></i> Create Account
        </a>
      </div>
      <div class="form-footer">
        Don't have an account? <a href="signup.html">Sign up here</a>
      </div>
    </form>
  </div>
</div>

</body>
</html>
