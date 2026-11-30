<?php
/**
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;

$registrationActive = Configure::read('Users.Registration.active');
$emailRequired = Configure::read('Users.Email.required');
?>

<div class="users form">
    <?php echo $this->Flash->render('auth') ?>

    <?php echo $this->Form->create() ?>
    <fieldset>
        <legend><?php echo __d('cake_d_c/users', 'Authentication') ?></legend>
        <?php
        echo $this->Form->control('email', ['label' => __d('cake_d_c/users', 'Email'), 'required' => true]);
        echo $this->Form->control('password', ['label' => __d('cake_d_c/users', 'Password'), 'required' => true]);

        if (Configure::read('Users.reCaptcha.login')) {
            echo $this->User->addReCaptcha();
        }

        if (Configure::read('Users.RememberMe.active')) {
            echo $this->Form->control(Configure::read('Users.Key.Data.rememberMe'), [
                'type' => 'checkbox',
                'label' => __d('cake_d_c/users', 'Remember me'),
                'checked' => Configure::read('Users.RememberMe.checked')
            ]);
        }
        ?>

        <div class="form-buttons">
            <?php echo $this->Form->button(__d('cake_d_c/users', 'Log in')) ?>
        </div>
    </fieldset>
    <?php echo $this->Form->end() ?>

    <?php
    // Navigation, not actions: as buttons these outranked the one thing the page is for,
    // and four of them across a 480px card always wrapped to a second row.
    $alt = [];
    if ($registrationActive) {
        $alt[] = $this->Html->link(__d('cake_d_c/users', 'Create an account'), ['action' => 'register']);
    }
    if ($emailRequired) {
        $alt[] = $this->Html->link(__d('cake_d_c/users', 'Forgot your password?'), ['action' => 'requestResetPassword']);
        $alt[] = $this->Html->link(__d('cake_d_c/users', 'Resend activation email'), ['action' => 'resendTokenValidation']);
    }
    if ($alt) {
        echo '<p class="form-alt">' . implode('<span aria-hidden="true">&middot;</span>', $alt) . '</p>';
    }
    ?>
</div>
