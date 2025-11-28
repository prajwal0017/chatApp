<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register</title>
    <link rel="stylesheet" href="<?php echo base_url('assets/style.css'); ?>">
</head>
<body>

<div class="login-container">
    <h2>Register</h2>

    <?php if (isset($error)) : ?>
    <p style="color:red;"><?= $error ?></p>
<?php endif; ?>

    <form action="<?php echo site_url('auth/register_submit'); ?>" method="POST">
        <label>Username</label>
        <input type="text" name="username" required>

        <label>Password</label>
        <input type="password" name="password" required>
        <p class="small-text">
        already have an account?
        <a href="<?php echo site_url('auth/login'); ?>" class="link">login</a>
        </p>
        <button type="submit" class="btn">Register</button>
    </form>
    
</div>

</body>
</html>
