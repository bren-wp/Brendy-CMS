<?php defined('BRENDY') or die('Brendy CMS.'); ?>
<?php if (!empty($moveChoices['sources'])): ?>
<form method="post" action="<?php echo Theme::escape(HTML_PATH_ADMIN_ROOT.'content') ?>" id="brendy-move-form" class="brendy-move-panel mt-4">
    <input type="hidden" name="tokenCSRF" value="<?php echo Theme::escape($security->getTokenCSRF()) ?>">
    <h3><?php echo Theme::escape($L->g('Move to another parent')) ?></h3>
    <p class="text-muted"><?php echo Theme::escape($L->g('The URL of the page and its descendants will change. Select a destination and confirm.')) ?></p>
    <label class="form-label" for="brendy-move-source"><?php echo Theme::escape($L->g('Select page')) ?></label>
    <select class="form-select" name="move_source" id="brendy-move-source" required>
        <option value=""><?php echo Theme::escape($L->g('Select page')) ?></option>
        <?php foreach ($moveChoices['sources'] as $item): ?>
            <option value="<?php echo Theme::escape($item['token']) ?>" data-page-key="<?php echo Theme::escape($item['key']) ?>"><?php echo Theme::escape(($item['title'] !== '' ? $item['title'].' — ' : '').$item['key']) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="form-label mt-2" for="brendy-move-target"><?php echo Theme::escape($L->g('Destination parent')) ?></label>
    <select class="form-select" name="move_target" id="brendy-move-target" required>
        <option value=""><?php echo Theme::escape($L->g('Destination parent')) ?></option>
        <?php foreach ($moveChoices['targets'] as $item): ?>
            <option value="<?php echo Theme::escape($item['token']) ?>" data-page-key="<?php echo Theme::escape($item['key']) ?>"><?php echo Theme::escape($item['key']==='' ? $L->g('Root pages') : ($item['title'] !== '' ? $item['title'].' — ' : '').$item['key']) ?></option>
        <?php endforeach; ?>
    </select>
    <div id="brendy-move-drop" class="brendy-move-drop my-3" role="status"><?php echo Theme::escape($L->g('Drop a page here to select it for moving')) ?></div>
    <label class="form-check"><input class="form-check-input" type="checkbox" name="move_confirm" value="1" required>
    <span class="form-check-label"><?php echo Theme::escape($L->g('Confirm URL change for the complete subtree')) ?></span></label>
    <button type="submit" class="btn btn-primary mt-2"><?php echo Theme::escape($L->g('Move content')) ?></button>
</form>
<?php endif; ?>
