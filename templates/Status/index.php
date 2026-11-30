<div class="submissions index content">
    <div class="submissions-header">
        <h2><?php echo __('Submission status') ?></h2>
        <div class="submissions-action">
            <?php echo $this->AuthLink->link(__('New'), ['action' => 'add'], ['class' => 'button']) ?>
        </div>
    </div>

    
    <div class="table-responsive">
        <table class="tb">
            <thead>
                <tr>
                    <th class="tb-id"><?php echo $this->Paginator->sort('id', 'ID') ?></th>
                    <th><?php echo $this->Paginator->sort('name') ?></th>
                    <th class="tb-actions"><?php echo __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($status as $s) { ?>
                <tr>
                    <td class="tb-id"><?php echo $this->Number->format($s->id) ?></td>
                    <td><?php echo h($s->name) ?></td>
                    <td class="tb-actions">
                        <?php echo $this->AuthLink->link('<i class="bi bi-pencil-square"></i>', ['action' => 'edit', $s->id], ['escape' => false]) ?>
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