<?php [$label, $color] = \App\Models\Scene::STATUSES[$status] ?? [$status, 'slate']; ?><span class="badge badge-<?= e($color) ?>"><?= e($label) ?></span>
