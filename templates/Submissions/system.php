<?php
/**
 * Configuration tab: the data-centre-list widget over the submission's stored JSON,
 * as on io-500-webpage's Configuration tab.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Submission $submission
 * @var bool $hasJson Whether webroot/files/submissions/<id>.json exists.
 */
$this->Html->css('submission-view', ['block' => true]);
?>
<div class="subview sp sp-config">

    <?php echo $this->element('submission_header', ['active' => 'configuration']) ?>

    <?php if ($hasJson) : ?>
        <?php echo $this->Form->create($submission) ?>
        <div id="dcl_wrap"></div>
        <div class="form-buttons">
            <?php
            echo $this->Form->control('json', ['label' => false]);
            echo $this->Form->button(__('Submit'), ['id' => 'submit-site', 'class' => 'hidden']);
            ?>
        </div>
        <?php echo $this->Form->end() ?>
    <?php else : ?>
        <div class="message message-warning" role="status">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <span><?php echo __('No configuration file was uploaded for this submission, so the data centre list cannot be drawn.') ?></span>
        </div>
    <?php endif; ?>

</div>

<?php
if (!$hasJson) {
    return;
}

echo $this->Html->css([
    'dcl.min.css'
]);

echo $this->Html->script(
    [
        'js-yaml.min.js',
        'c3.min.js',
        'd3.min.js',
        'jquery.min.js',
        'math.min.js',
        'dcl.js',
        'dcl-load.js',
        'dcl-move.js',
        'dcl-vis.js'
    ],
    [
        'block' => 'scriptBottom'
    ]
);

$url_site = $this->Url->build([
    'controller' => 'webroot',
    'action' => 'files',
    'submissions',
    $submission->id . '.json'
]);


$url_schema = $this->Url->build([
    'controller' => 'webroot',
    'action' => 'model',
    'schema-io500.json'
]);

$this->Html->scriptBlock(
    "
    $(document).ready(function() {
        var spinner = $('#loader');

        dcl_draw_graph = false;
        dcl_draw_table = false;
        dcl_draw_toolbar = false;
        dcl_draw_aggregation = false;
        dcl_global_readonly = true;

        dcl_schema = '" . $url_schema . "';
        dcl_site =  '" . $url_site . "';

        dcl_startup();

        $('#submit-site').click(function(event) {
            event.preventDefault();

            return false;
        });
    });
    ",
    [
        'block' => 'scriptBottom'
    ]
);
?>

<div id="loader"></div>