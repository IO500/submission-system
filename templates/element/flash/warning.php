<?php
/**
 * @var \App\View\AppView $this
 * @var string $message
 * @var array $params
 *
 * Rendered inline at the top of the page. The previous version interpolated $message
 * straight into an iziToast JavaScript string literal, so any quote in a flashed value
 * broke out of it - escaping here is the point, not decoration.
 */
if (!isset($params['escape']) || $params['escape'] !== false) {
    $message = h($message);
}
?>
<div class="message message-warning" role="alert">
    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
    <span><?php echo $message ?></span>
</div>
