<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Status $status
 */
?>
<div class="submissions-header">
    <h2><?php echo __('Edit status') ?></h2>
    <div class="submissions-action">
        <?php echo $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'button-navigation']) ?>
    </div>
</div>

<div class="record form">
    <?php echo $this->Form->create($status) ?>
    <fieldset>
        <legend><?php echo __('Status') ?></legend>
        <?php
        echo $this->Form->control('name');
        ?>
        <div class="form-buttons">
            <?php echo $this->Form->button(__('Save')) ?>
        </div>
    </fieldset>
    <?php echo $this->Form->end() ?>
</div>
