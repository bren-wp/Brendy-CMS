<?php defined('BRENDY') or die('Brendy CMS.'); ?>
<details class="brendy-block-panel mb-3">
    <summary class="fw-semibold"><?php echo Theme::escape($L->g('Content blocks')) ?></summary>
    <div id="brendy-block-builder" class="brendy-block-builder mt-3"
         data-invalid="<?php echo Theme::escape($L->g('Enter valid block fields')) ?>"
         data-inserted="<?php echo Theme::escape($L->g('Block inserted')) ?>"
         data-unavailable="<?php echo Theme::escape($L->g('Editor is not ready')) ?>">
        <div><label class="form-label" for="brendy-block-type"><?php echo Theme::escape($L->g('Block type')) ?></label>
        <select id="brendy-block-type" class="form-select">
            <?php foreach (array('heading'=>'Heading','paragraph'=>'Paragraph','image'=>'Image','button'=>'Button',
                'section'=>'Section','container'=>'Container','columns'=>'Columns','spacer'=>'Spacer','divider'=>'Divider',
                'faq'=>'FAQ','table'=>'Table','cta'=>'Call to action') as $id=>$label): ?>
                <option value="<?php echo Theme::escape($id) ?>"><?php echo Theme::escape($L->g($label)) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div data-block-field="text"><label class="form-label" for="brendy-block-text"><?php echo Theme::escape($L->g('Block text')) ?></label>
            <textarea id="brendy-block-text" class="form-control" rows="2" maxlength="4000"></textarea></div>
        <div data-block-field="extra"><label class="form-label" for="brendy-block-extra"><?php echo Theme::escape($L->g('Additional text')) ?></label>
            <textarea id="brendy-block-extra" class="form-control" rows="2" maxlength="4000"></textarea></div>
        <div data-block-field="url"><label class="form-label" for="brendy-block-url"><?php echo Theme::escape($L->g('URL')) ?></label>
            <input id="brendy-block-url" class="form-control" type="text" inputmode="url" maxlength="2048"></div>
        <div data-block-field="level"><label class="form-label" for="brendy-block-level"><?php echo Theme::escape($L->g('Heading level')) ?></label>
            <select id="brendy-block-level" class="form-select"><option value="2">H2</option><option value="3">H3</option><option value="4">H4</option></select></div>
        <div data-block-field="size"><label class="form-label" for="brendy-block-size"><?php echo Theme::escape($L->g('Spacing')) ?></label>
            <select id="brendy-block-size" class="form-select"><option value="small"><?php echo Theme::escape($L->g('Small')) ?></option><option value="medium"><?php echo Theme::escape($L->g('Medium')) ?></option><option value="large"><?php echo Theme::escape($L->g('Large')) ?></option></select></div>
        <p data-block-help="image" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Image text is alternative text. Additional text is the caption.')) ?></p>
        <p data-block-help="table" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter two column headings separated by a vertical bar. Enter one row per line with two cells separated by a vertical bar.')) ?></p>
        <p data-block-help="cta" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Block text is the heading. Additional text is the link label.')) ?></p>
        <div><button id="brendy-block-insert" type="button" class="btn btn-primary"><?php echo Theme::escape($L->g('Insert block')) ?></button>
        <span id="brendy-block-status" class="small ms-2" role="status" aria-live="polite"></span></div>
    </div>
</details>
<script src="<?php echo Theme::escape(HTML_PATH_ROOT.'jezgra/urednik/page-blocks.js?v='.BRENDY_BUILD) ?>" defer></script>
