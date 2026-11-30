<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ReproducibilityScore $reproducibilityScore
 */
?>
<div class="submissions-header">
    <h2><?php echo __('Edit reproducibility score') ?></h2>
    <div class="submissions-action">
        <?php echo $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'button-navigation']) ?>
    </div>
</div>

<div class="record form">
    <?php echo $this->Form->create($reproducibilityScore) ?>
    <fieldset>
        <legend><?php echo __('Reproducibility score') ?></legend>
        <?php
        echo $this->Form->control('name');
        echo $this->Form->control('description');
        ?>
        <div class="form-buttons">
            <?php echo $this->Form->button(__('Save')) ?>
        </div>
    </fieldset>
    <?php echo $this->Form->end() ?>
</div>
