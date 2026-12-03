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
                'faq'=>'FAQ','table'=>'Table','cta'=>'Call to action',
                'icon'=>'Icon','gallery'=>'Gallery','document'=>'Document','services'=>'Services','pricing'=>'Pricing','team'=>'Team','testimonials'=>'Testimonials','partners'=>'Partners','accordion'=>'Accordion','contact-details'=>'Contact details','social-links'=>'Social links','opening-hours'=>'Opening hours','statistics'=>'Statistics','timeline'=>'Timeline','portfolio'=>'Portfolio',
                'slider'=>'Slider','video'=>'Video','audio'=>'Audio','tabs'=>'Tabs','modal'=>'Modal','countdown'=>'Countdown',
                'posts'=>'Posts','categories'=>'Categories','related-content'=>'Related content','breadcrumb'=>'Breadcrumb','search'=>'Search','map'=>'Map','contact-form'=>'Contact form') as $id=>$label): ?>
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
        <p data-block-help="icon" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Use star, check, heart, info or arrow as the icon name.')) ?></p>
        <p data-block-help="gallery" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one image per line as alternative text | URL.')) ?></p>
        <p data-block-help="partners" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one partner per line as name | URL.')) ?></p>
        <p data-block-help="social-links" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one link per line as name | URL.')) ?></p>
        <p data-block-help="opening-hours" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one item per line as label | value.')) ?></p>
        <p data-block-help="statistics" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one item per line as label | value.')) ?></p>
        <p data-block-help="timeline" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one item per line as label | value.')) ?></p>
        <p data-block-help="slider" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one image per line as alternative text | URL.')) ?></p>
        <p data-block-help="video" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter a direct media file URL and its descriptive label.')) ?></p>
        <p data-block-help="audio" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter a direct media file URL and its descriptive label.')) ?></p>
        <p data-block-help="tabs" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter one item per line as label | value.')) ?></p>
        <p data-block-help="countdown" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter a UTC date in additional text, for example 2027-01-01T12:00:00Z.')) ?></p>
        <p data-block-help="posts" class="small text-muted mb-0"><?php echo Theme::escape($L->g('This block uses current public site data.')) ?></p>
        <p data-block-help="categories" class="small text-muted mb-0"><?php echo Theme::escape($L->g('This block uses current public site data.')) ?></p>
        <p data-block-help="related-content" class="small text-muted mb-0"><?php echo Theme::escape($L->g('This block uses current public site data.')) ?></p>
        <p data-block-help="breadcrumb" class="small text-muted mb-0"><?php echo Theme::escape($L->g('This block uses current public site data.')) ?></p>
        <p data-block-help="search" class="small text-muted mb-0"><?php echo Theme::escape($L->g('This block uses current public site data.')) ?></p>
        <p data-block-help="map" class="small text-muted mb-0"><?php echo Theme::escape($L->g('Enter latitude and longitude separated by a comma. The external map loads only on request.')) ?></p>
        <p data-block-help="contact-form" class="small text-muted mb-0"><?php echo Theme::escape($L->g('The contact form sends to the configured contact recipient email address. Mail delivery must be configured on the host.')) ?></p>
        <div><button id="brendy-block-insert" type="button" class="btn btn-primary"><?php echo Theme::escape($L->g('Insert block')) ?></button>
        <button id="brendy-block-queue" type="button" class="btn btn-outline-secondary"><?php echo Theme::escape($L->g('Add to layout')) ?></button>
        <span id="brendy-block-status" class="small ms-2" role="status" aria-live="polite"></span></div>
    </div>
</details>
<details class="brendy-block-panel mb-3">
    <summary class="fw-semibold"><?php echo Theme::escape($L->g('Structured layout')) ?></summary>
    <div id="brendy-layout" class="mt-3"
        data-root="<?php echo Theme::escape($L->g('Layout root')) ?>"
        data-section="<?php echo Theme::escape($L->g('Section')) ?>"
        data-columns="<?php echo Theme::escape($L->g('Columns')) ?>"
        data-column="<?php echo Theme::escape($L->g('Column')) ?>"
        data-up="<?php echo Theme::escape($L->g('Move up')) ?>"
        data-down="<?php echo Theme::escape($L->g('Move down')) ?>"
        data-remove="<?php echo Theme::escape($L->g('Remove')) ?>"
        data-stale="<?php echo Theme::escape($L->g('Content changed. Reload the layout before applying.')) ?>"
        data-loaded="<?php echo Theme::escape($L->g('Layout loaded')) ?>"
        data-applied="<?php echo Theme::escape($L->g('Layout applied to editor')) ?>"
        data-invalid="<?php echo Theme::escape($L->g('Invalid layout or layout limit reached')) ?>">
        <p class="small text-muted"><?php echo Theme::escape($L->g('Load the saved layout, select a parent, add blocks, and apply changes. Save the page to persist the layout.')) ?></p>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-outline-secondary" data-layout-action="load"><?php echo Theme::escape($L->g('Load layout')) ?></button>
            <button type="button" class="btn btn-outline-secondary" data-layout-action="section"><?php echo Theme::escape($L->g('Add section')) ?></button>
            <button type="button" class="btn btn-outline-secondary" data-layout-action="columns"><?php echo Theme::escape($L->g('Add two columns')) ?></button>
            <button type="button" class="btn btn-primary" data-layout-action="apply"><?php echo Theme::escape($L->g('Apply layout')) ?></button>
        </div>
        <div class="brendy-layout-tree" data-layout-tree></div>
        <p class="small" role="status" data-layout-status></p>
    </div>
</details>
<script src="<?php echo Theme::escape(HTML_PATH_ROOT.'jezgra/urednik/page-blocks.js?v='.BRENDY_BUILD) ?>" defer></script>
<script src="<?php echo Theme::escape(HTML_PATH_ROOT.'jezgra/urednik/page-layout.js?v='.BRENDY_BUILD) ?>" defer></script>
