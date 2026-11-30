<?php
/**
 * Site header: the IO500 lockup and session actions on one row, the section bar beneath.
 *
 * Account/Logout are session actions rather than sections, so they sit with the role badge
 * and keep the section list down to one line. Every section goes through AuthLink, which
 * returns an empty string for anything the current role may not reach - an empty <li> would
 * still take its padding and leave a hole in the bar, so only non-empty links are emitted.
 *
 * @var \App\View\AppView $this
 */
$here = strtolower((string)$this->getRequest()->getParam('controller'));
$nowAction = strtolower((string)$this->getRequest()->getParam('action'));

// AuthLink asks the authorization service whether the current identity may reach a
// URL, and throws if the request carries no 'authorization' attribute. An exception
// raised before AuthorizationMiddleware runs - a malformed JSON body rejected by
// BodyParserMiddleware, say - leaves it unset, so rendering the error page through
// this layout would throw a second time and replace the 400/500 page with a bare
// "An Internal Server Error Occurred". On those requests the brand renders alone.
$canAuthLink = $this->getRequest()->getAttribute('authorization') !== null;

// label, url, controller to match, action to match (null = any action on that controller)
$sections = [
    [__('My submissions'), ['controller' => 'submissions', 'action' => 'mine', 'plugin' => null], 'submissions', 'mine'],
    [__('New submission'), ['controller' => 'submissions', 'action' => 'add', 'plugin' => null], 'submissions', 'add'],
    [__('All submissions'), ['controller' => 'submissions', 'action' => 'index', 'plugin' => null], 'submissions', null],
    [__('Releases'), ['controller' => 'releases', 'action' => 'index', 'plugin' => null], 'releases', null],
    [__('List types'), ['controller' => 'types', 'action' => 'index', 'plugin' => null], 'types', null],
    [__('Status'), ['controller' => 'status', 'action' => 'index', 'plugin' => null], 'status', null],
    [__('Scores'), ['controller' => 'reproducibilityScores', 'action' => 'index', 'plugin' => null], 'reproducibilityscores', null],
    [__('Users'), ['controller' => 'users', 'action' => 'index', 'plugin' => 'CakeDC/Users'], 'users', 'index'],
];
?>
<nav>
    <div class="container navigation">
        <div class="brand">
            <div class="logo">
                <?php echo $this->Html->link('', '/', [
                    'escape' => false,
                    'title' => 'IO500 Hub',
                    'aria-label' => __('IO500 Hub — Home'),
                ]) ?>
                <span class="logo-rule" aria-hidden="true"></span>
                <span class="logo-tag">
                    <span><?php echo __('Submission') ?></span>
                    <span><?php echo __('System') ?></span>
                </span>
            </div>

            <div class="session">
                <?php
                if ($canAuthLink) :
                // Guests have no Auth.role, so the badge is simply absent for them.
                // 'user' is what the column holds for an ordinary account; "Submitter" is
                // what that person is here, and it stays grey so the red chip means a
                // role that can act on other people's submissions.
                $role = (string)$this->getRequest()->getSession()->read('Auth.role');
                $roleLabels = [
                    'user' => __('Submitter'),
                    'committee' => __('Committee'),
                    'admin' => __('Admin'),
                    'superuser' => __('Superuser'),
                ];
                if ($role !== '') {
                    echo '<span class="fs-tag' . ($role === 'user' ? ' fs-tag-muted' : '') . '">'
                        . h(strtoupper($roleLabels[$role] ?? $role)) . '</span>';
                }
                echo $this->AuthLink->link(__('Account'), [
                    'controller' => 'users',
                    'action' => 'profile',
                    'plugin' => null,
                ]);
                echo $this->AuthLink->link(__('Logout'), '/logout');
                endif;
                ?>
            </div>
        </div>

        <?php
        $items = '';
        foreach ($canAuthLink ? $sections : [] as [$label, $url, $controller, $action]) {
            $active = $here === $controller && ($action === null || $nowAction === $action);
            $link = $this->AuthLink->link($label, $url, $active ? ['class' => 'is-active'] : []);
            if (!empty($link)) {
                $items .= '<li>' . $link . '</li>';
            }
        }
        ?>
        <?php if ($items !== '') : ?>
            <ul class="links"><?php echo $items ?></ul>
        <?php endif; ?>
    </div>
</nav>
