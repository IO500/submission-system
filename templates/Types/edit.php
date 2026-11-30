<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Type $type
 */
?>
<div class="submissions-header">
    <h2><?php echo __('Edit list type') ?></h2>
    <div class="submissions-action">
        <?php echo $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'button-navigation']) ?>
    </div>
</div>

<div class="record form">
    <?php echo $this->Form->create($type) ?>
    <fieldset>
        <legend><?php echo __('List type') ?></legend>
        <?php
        echo $this->Form->control('name');
        echo $this->Form->control('url');
        ?>
        <div class="form-buttons">
            <?php echo $this->Form->button(__('Save')) ?>
        </div>
    </fieldset>
    <?php echo $this->Form->end() ?>
</div>
