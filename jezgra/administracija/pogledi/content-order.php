<?php defined('BRENDY') or die('Brendy CMS.'); ?>
<p><a class="btn btn-outline-secondary" href="<?php echo Theme::escape(HTML_PATH_ADMIN_ROOT.'content') ?>"><?php echo Theme::escape($L->g('Content')) ?></a></p>
<h3><?php echo Theme::escape($L->g('Reorder static pages')) ?></h3>
<?php if (!is_array($orderRows)): ?>
    <div class="alert alert-warning" role="alert"><?php echo Theme::escape($L->g('Content order rejected. Reload the complete group.')) ?></div>
<?php else: ?>
    <p class="text-muted"><?php echo Theme::escape($L->g('Drag pages or use the move buttons. Only the order within this parent changes.')) ?></p>
    <p><strong><?php echo Theme::escape($orderParent === '' ? $L->g('Root pages') : $orderParent) ?></strong>
    <?php if ($orderParent !== ''): ?>
        <a class="btn btn-sm btn-outline-secondary ms-2" href="<?php echo Theme::escape(HTML_PATH_ADMIN_ROOT.'content?'.http_build_query(array('order_parent'=>BrendyAdminContentOrder::parentOf($orderParent)), '', '&', PHP_QUERY_RFC3986)) ?>"><?php echo Theme::escape($L->g('Parent group')) ?></a>
    <?php endif; ?></p>
    <?php if (!$orderRows): ?>
        <p class="text-muted"><?php echo Theme::escape($L->g('There are no static pages at this moment.')) ?></p>
    <?php else: ?>
    <form method="post" action="<?php echo Theme::escape(HTML_PATH_ADMIN_ROOT.'content') ?>" id="brendy-order-form">
        <input type="hidden" name="tokenCSRF" value="<?php echo Theme::escape($security->getTokenCSRF()) ?>">
        <input type="hidden" name="order_parent" value="<?php echo Theme::escape($orderParent) ?>">
        <ol class="list-group brendy-order-list" id="brendy-order-list">
        <?php foreach ($orderRows as $row): ?>
            <li class="list-group-item brendy-order-row" draggable="true">
                <input type="hidden" name="order_tokens[]" value="<?php echo Theme::escape($row['token']) ?>">
                <i class="bi bi-grip-vertical" aria-hidden="true" draggable="true"></i>
                <span class="brendy-order-label"><strong><?php echo Theme::escape($row['title'] !== '' ? $row['title'] : $L->g('Empty title')) ?></strong>
                <span class="d-block small text-muted"><?php echo Theme::escape($row['key']) ?></span></span>
                <div class="brendy-order-actions">
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-order-move="up" aria-label="<?php echo Theme::escape($L->g('Move up').' '.$row['key']) ?>"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-order-move="down" aria-label="<?php echo Theme::escape($L->g('Move down').' '.$row['key']) ?>"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
                    <a class="btn btn-sm btn-outline-secondary" href="<?php echo Theme::escape(HTML_PATH_ADMIN_ROOT.'content?'.http_build_query(array('order_parent'=>$row['key']), '', '&', PHP_QUERY_RFC3986)) ?>"><?php echo Theme::escape($L->g('Child pages')) ?></a>
                </div>
            </li>
        <?php endforeach; ?>
        </ol>
        <?php if (!empty($moveChoices['sources'])): ?>
    <div id="brendy-move-drop" class="brendy-move-drop my-3" role="status"><?php echo Theme::escape($L->g('Drop a page here to select it for moving')) ?></div>
        <?php endif; ?>
        <p class="visually-hidden" role="status" id="brendy-order-status"></p>
        <button class="btn btn-primary mt-3" type="submit" id="brendy-order-save" disabled><?php echo Theme::escape($L->g('Save order')) ?></button>
        <noscript><p class="text-muted"><?php echo Theme::escape($L->g('JavaScript is required to reorder pages.')) ?></p></noscript>
    </form>
    <?php if (!empty($moveChoices)): include __DIR__.'/content-move.php'; endif; ?>
    <script nonce="<?php echo htmlspecialchars(brendyCspNonce(), ENT_QUOTES | ENT_SUBSTITUTE, CHARSET) ?>">
    (function () {
        const list = document.getElementById('brendy-order-list');
        const save = document.getElementById('brendy-order-save');
        const status = document.getElementById('brendy-order-status');
        const initial = Array.from(list.children);
        let dragged = null;
        function update(row) {
            const rows = Array.from(list.children);
            rows.forEach(function (item, i) {
                item.querySelector('[data-order-move="up"]').disabled = i === 0;
                item.querySelector('[data-order-move="down"]').disabled = i === rows.length - 1;
            });
            save.disabled = rows.every(function (item, i) { return item === initial[i]; });
            if (row) status.textContent = row.querySelector('.brendy-order-label').textContent.trim() + ' — ' + (rows.indexOf(row)+1) + '/' + rows.length;
        }
        list.addEventListener('click', function (e) {
            const button = e.target.closest('[data-order-move]');
            if (!button || button.disabled) return;
            const row = button.closest('.brendy-order-row');
            if (button.dataset.orderMove === 'up' && row.previousElementSibling) list.insertBefore(row,row.previousElementSibling);
            if (button.dataset.orderMove === 'down' && row.nextElementSibling) list.insertBefore(row.nextElementSibling,row);
            update(row);
            if (button.disabled) row.querySelector('[data-order-move]:not([disabled])')?.focus();
            else button.focus();
        });
        list.addEventListener('dragstart', function(e) {
            if (e.target.closest('a,button,input')) { e.preventDefault(); dragged = null; return; }
            dragged = e.target.closest('.brendy-order-row');
            if (!dragged || !e.dataTransfer) return;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain','brendy-order');
            e.dataTransfer.setData('application/x-brendy-page',dragged.querySelector('input').value);
        });
        list.addEventListener('dragover', function(e) { if (dragged) e.preventDefault(); });
        list.addEventListener('drop', function(e) {
            if (!dragged) return;
            e.preventDefault();
            const target = e.target.closest('.brendy-order-row');
            if (target && target !== dragged) {
                const rect = target.getBoundingClientRect();
                list.insertBefore(dragged, e.clientY < rect.top + rect.height/2 ? target : target.nextElementSibling);
                update(dragged);
            }
            dragged = null;
        });
        list.addEventListener('dragend', function() { dragged = null; });
        const drop = document.getElementById('brendy-move-drop');
        const source = document.getElementById('brendy-move-source');
        const destination = document.getElementById('brendy-move-target');
        if (drop && source && destination) {
            function filterDestinations() {
                const key = source.selectedOptions[0]?.dataset.pageKey;
                const currentParent = key ? key.substring(0,key.lastIndexOf('/') < 0 ? 0 : key.lastIndexOf('/')) : null;
                Array.from(destination.options).forEach(function(option) {
                    const target = option.dataset.pageKey;
                    option.disabled = key !== undefined && target !== undefined &&
                        (target === key || target.startsWith(key + '/') || target === currentParent);
                    if (option.disabled && option.selected) destination.value = '';
                });
            }
            source.addEventListener('change',filterDestinations);
            drop.addEventListener('dragover',function(e) {
                if (dragged) { e.preventDefault(); if (e.dataTransfer) e.dataTransfer.dropEffect = 'move'; }
            });
            drop.addEventListener('drop',function(e) {
                if (!dragged) return;
                e.preventDefault();
                if (!e.dataTransfer || e.dataTransfer.getData('application/x-brendy-page') !== dragged.querySelector('input').value) { dragged = null; return; }
                const key = dragged.querySelector('input').value.split(':')[0];
                const option = Array.from(source.options).find(function(item) { return item.dataset.pageKey === key; });
                if (option) { source.value = option.value; filterDestinations(); destination.focus(); }
                dragged = null;
            });
            filterDestinations();
        }
        update(null);
    })();
    </script>
    <?php endif; ?>
<?php endif; ?>
