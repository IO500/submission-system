<div class="users form">
    <?php echo $this->Form->create() ?>

    <?php echo $this->Flash->render('auth') ?>
    <?php echo $this->Flash->render() ?>
    <fieldset>
        <legend><?php echo __d('cake_d_c/users', 'TWO-FACTOR AUTHENTICATION') ?></legend>

        <?php if (!empty($secretDataUri)) { ?>
            <p class="center">
                <img src="<?php echo $secretDataUri ?>"
                     alt="<?php echo __d('cake_d_c/users', 'Authenticator QR code') ?>"/>
            </p>
        <?php } ?>
        <?php echo $this->Form->control('code', [
            'required' => true,
            'label' => __d('cake_d_c/users', 'Verification Code')
        ]) ?>

        <div class="form-buttons">
            <?php echo $this->Form->button(
                '<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> '
                    . __d('cake_d_c/users', 'Verify'),
                ['escapeTitle' => false]
            ) ?>
        </div>
    </fieldset>
    <?php echo $this->Form->end() ?>
</div>
