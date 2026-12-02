<?php
use App\Core\Catalog;

[$label, $color] = Catalog::STATUSES[$status] ?? [$status, 'slate'];
?><span class="badge badge-<?= e($color) ?>"><?= e($label) ?></span>
