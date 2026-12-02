<?php

use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var string $appName */
/** @var string|null $brandHref */
/** @var string|null $brandSub */
?>
<a class="brand" href="<?= View::e($brandHref ?? '/') ?>">
    <span class="brand-mark"><?= Icon::svg('wallet', 17) ?></span>
    <span>
        <?= View::e($appName) ?>
        <?php if (!empty($brandSub)) : ?><small><?= View::e($brandSub) ?></small><?php endif; ?>
    </span>
</a>
