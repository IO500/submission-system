<div class="submissions index content">
    <div class="submissions-header">
        <h2><?php echo __('Releases') ?></h2>
        <div class="submissions-action">
            <?php
            if ($next_release?->release_date && $next_release->release_date->i18nFormat('yyyy-MM-dd') <= date('Y-m-d')) {
            echo $this->AuthLink->postLink(__('Synchronize'), ['action' => 'synchronize'], ['confirm' => __('You are about to release the latest IO500 list to the PRODUCTION website. This will make the results public! Are you absolutely sure ou want to proceed?'), 'class' => 'button synchronize']);
            }
            echo $this->AuthLink->link(__('New'), ['action' => 'add'], ['class' => 'button']);
            ?>
        </div>
    </div>


    <div class="table-responsive">
        <table class="tb">
            <thead>
                <tr>
                    <th class="tb-id"><?php echo $this->Paginator->sort('id', 'ID') ?></th>
                    <th><?php echo $this->Paginator->sort('acronym') ?></th>
                    <th><?php echo $this->Paginator->sort('release_date') ?></th>
                    <th class="tb-checklist"><?php echo __('Checklist') ?></th>
                    <th class="tb-actions"><?php echo __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($releases as $release) { ?>
                <tr>
                    <td class="tb-id"><?php echo $this->Number->format($release->id) ?></td>
                    <td><?php echo h($release->acronym) ?></td>
                    <td><?php echo $release->release_date
                        ? '<span class="date">' . h($release->release_date->i18nFormat('yyyy-MM-dd')) . '</span>'
                        : '&mdash;' ?></td>
                    <td class="tb-checklist">
                        <?php
                        $items = $release->checklist ?? [];
                        $total = count($items);
                        if ($total === 0) {
                            echo '&mdash;';
                        } else {
                            $done = 0;
                            foreach ($items as $i) {
                                if (($i['status'] ?? 'pending') === 'done') { $done++; }
                            }
                            $pct = (int)round($done * 100 / $total);
                            $pillClass = $done === $total ? 'status-done' : 'status-pending';
                            echo '<strong class="status ' . $pillClass . '">' . $done . ' / ' . $total . ' (' . $pct . '%)</strong>';
                        }
                        ?>
                    </td>
                    <td class="tb-actions">
                        <?php echo $this->AuthLink->link('<i class="bi bi-eye"></i>', ['action' => 'view', $release->id], ['escape' => false]) ?>
                        <?php echo $this->AuthLink->link('<i class="bi bi-pencil-square"></i>', ['action' => 'edit', $release->id], ['escape' => false]) ?>
                        <?php echo $this->AuthLink->link('<i class="bi bi-list-check"></i>', ['action' => 'checklist', $release->id], ['escape' => false]) ?>
                    </td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="paginator">
        <ul class="pagination">
            <?php
            echo $this->Paginator->first('<<');
            echo $this->Paginator->prev('<');
            echo $this->Paginator->numbers();
            echo $this->Paginator->next('>');
            echo $this->Paginator->last('>>');
            ?>
        </ul>
    </div>
</div>
