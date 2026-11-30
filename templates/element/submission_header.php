<?php
/**
 * Shared submission header: system name, a line of institution / storage / release, the
 * download and data-centre actions, and the Summary / Configuration / Reproducibility
 * tabs. Ported from io-500-webpage's element of the same name; the tabs point at the
 * hub's own actions, and the actions are the hub's downloads rather than the public
 * site's Files link.
 *
 * The caller must wrap this in `.subview sp` and load submission-view.css.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Submission $submission
 * @var string $active One of 'summary', 'configuration', 'reproducibility'.
 */
$squash = fn($v) => trim((string)preg_replace('/\s+/', ' ', (string)$v));
$vendor = $squash($submission->information_storage_vendor);
$fsName = $squash($submission->information_filesystem_name ?: $submission->information_filesystem_type);
// Some file-system names already start with the vendor ("Huawei OceanStor Pacific").
$storage = $vendor !== '' && stripos($fsName, $vendor) === 0 ? $fsName : trim($vendor . ' ' . $fsName);
$lede = array_filter([
    h($squash($submission->information_institution)),
    h($storage),
    $submission->release ? h($submission->release->acronym) : '',
]);

$statusName = isset($submission->status) ? $submission->status->name : null;
$hasQuestionnaire = !empty($submission->questionnaire);
?>
<header class="sv-head">
    <div>
        <h1 class="sv-title"><?php echo h($squash($submission->information_system)) ?></h1>
        <p class="sv-lede">
            <?php echo implode(' · ', $lede) ?>
            <?php if ($statusName) : ?>
                <span class="status status-<?php echo (int)$submission->status_id ?>"><?php echo h($statusName) ?></span>
            <?php endif; ?>
        </p>
    </div>
    <div class="sv-actions">
        <?php
        if ($submission->cdcl_url) {
            echo $this->Html->link(__('Data center list'), $submission->cdcl_url, [
                'class' => 'button-navigation',
                'target' => '_blank',
            ]);
        }
        foreach ([['results', __('Results')], ['scripts', __('Scripts')], ['output', __('Output')]] as [$what, $label]) {
            echo $this->Html->link(
                '<i class="bi bi-cloud-arrow-down"></i> ' . $label,
                ['controller' => 'Submissions', 'action' => 'download', $submission->id, $what],
                ['escape' => false, 'class' => 'button'],
            );
        }
        ?>
    </div>
</header>

<nav class="sv-tabs">
    <a class="sv-tab<?php echo $active === 'summary' ? ' active' : '' ?>" href="<?php echo $this->Url->build(['controller' => 'Submissions', 'action' => 'view', $submission->id]) ?>"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><?php echo __('Summary') ?></a>
    <a class="sv-tab<?php echo $active === 'configuration' ? ' active' : '' ?>" href="<?php echo $this->Url->build(['controller' => 'Submissions', 'action' => 'system', $submission->id]) ?>"><i class="bi bi-sliders" aria-hidden="true"></i><?php echo __('Configuration') ?></a>
    <?php if ($hasQuestionnaire) : ?>
        <a class="sv-tab<?php echo $active === 'reproducibility' ? ' active' : '' ?>" href="<?php echo $this->Url->build(['controller' => 'Questionnaires', 'action' => 'view', $submission->id]) ?>"><i class="bi bi-patch-check" aria-hidden="true"></i><?php echo __('Reproducibility') ?></a>
    <?php endif; ?>
</nav>
