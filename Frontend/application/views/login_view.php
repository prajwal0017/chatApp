<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <link rel="stylesheet" href="<?php echo base_url('assets/style.css'); ?>">
</head>
<body>

<div class="login-container">
    <h2>Login</h2>

    <form action="<?php echo site_url('auth/login_submit'); ?>" method="POST">
        <label>Username</label>
        <input type="text" name="username" required>

        <label>Password</label>
        <input type="password" name="password" required>
        <p class="small-text">
        Don't have an account?
        <a href="<?php echo site_url('auth/register'); ?>" class="link">Register</a>
        </p>
         <button type="submit" class="btn">login</button>
         <?php if (isset($error)): ?>
    <p style="color:red;"><?php echo $error; ?></p>
<?php endif; ?>

    </form>
</div>

</body>
</html>
