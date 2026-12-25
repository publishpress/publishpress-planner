<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<div id="ppnotif-shortcode-browser" class="ppnotif-shortcode-browser" hidden>
    <div class="ppnotif-shortcode-browser__backdrop" data-ppnotif-shortcode-close></div>
    <div
        class="ppnotif-shortcode-browser__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ppnotif-shortcode-browser-title"
        aria-describedby="ppnotif-shortcode-browser-intro"
        tabindex="-1"
    >
        <div class="ppnotif-shortcode-browser__header">
            <div class="ppnotif-shortcode-browser__brand" aria-hidden="true">
                <span class="dashicons dashicons-email-alt"></span>
            </div>
            <h2 id="ppnotif-shortcode-browser-title">
                <?php echo esc_html($context['labels']['title']); ?>
            </h2>
            <button
                type="button"
                class="ppnotif-shortcode-browser__close"
                data-ppnotif-shortcode-close
                aria-label="<?php echo esc_attr($context['labels']['close']); ?>"
            >
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="ppnotif-shortcode-browser__body">
            <p id="ppnotif-shortcode-browser-intro">
                <?php echo esc_html($context['labels']['intro']); ?>
            </p>
            <p
                class="ppnotif-shortcode-browser__target"
                data-ppnotif-shortcode-target-notice
            ></p>

            <div class="ppnotif-shortcode-browser__search">
                <label class="screen-reader-text" for="ppnotif-shortcode-search">
                    <?php echo esc_html($context['labels']['search']); ?>
                </label>
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <input
                    type="search"
                    id="ppnotif-shortcode-search"
                    placeholder="<?php echo esc_attr($context['labels']['search_placeholder']); ?>"
                    autocomplete="off"
                />
            </div>

            <div
                class="ppnotif-shortcode-browser__filters"
                role="group"
                aria-label="<?php echo esc_attr($context['labels']['categories']); ?>"
            >
                <button
                    type="button"
                    class="ppnotif-shortcode-browser__filter is-active"
                    data-ppnotif-shortcode-filter="all"
                    aria-pressed="true"
                >
                    <?php echo esc_html($context['labels']['all']); ?>
                </button>
                <?php foreach ($context['groups'] as $groupKey => $group) : ?>
                    <button
                        type="button"
                        class="ppnotif-shortcode-browser__filter"
                        data-ppnotif-shortcode-filter="<?php echo esc_attr($groupKey); ?>"
                        aria-pressed="false"
                    >
                        <?php echo esc_html($group['label']); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="ppnotif-shortcode-browser__status" aria-live="polite" aria-atomic="true"></div>

            <div class="ppnotif-shortcode-browser__groups">
                <?php foreach ($context['groups'] as $groupKey => $group) : ?>
                    <section
                        class="ppnotif-shortcode-browser__group"
                        data-ppnotif-shortcode-group="<?php echo esc_attr($groupKey); ?>"
                    >
                        <h3><?php echo esc_html($group['label']); ?></h3>
                        <p><?php echo esc_html($group['description']); ?></p>
                        <div class="ppnotif-shortcode-browser__items">
                            <?php foreach ($group['items'] as $item) : ?>
                                <?php
                                $searchText = implode(
                                    ' ',
                                    [
                                        $group['label'],
                                        $group['description'],
                                        $item['label'],
                                        $item['field'],
                                        $item['code'],
                                    ]
                                );
                                ?>
                                <article
                                    class="ppnotif-shortcode-browser__item"
                                    data-ppnotif-shortcode-item
                                    data-ppnotif-shortcode-search="<?php echo esc_attr($searchText); ?>"
                                >
                                    <div class="ppnotif-shortcode-browser__item-details">
                                        <strong><?php echo esc_html($item['label']); ?></strong>
                                        <span>
                                            <?php echo esc_html($context['labels']['field']); ?>:
                                            <code><?php echo esc_html($item['field']); ?></code>
                                        </span>
                                        <code class="ppnotif-shortcode-browser__code">
                                            <?php echo esc_html($item['code']); ?>
                                        </code>
                                    </div>
                                    <div class="ppnotif-shortcode-browser__actions">
                                        <button
                                            type="button"
                                            class="button button-primary"
                                            data-ppnotif-shortcode-insert="<?php echo esc_attr($item['code']); ?>"
                                        >
                                            <?php echo esc_html($context['labels']['insert']); ?>
                                        </button>
                                        <button
                                            type="button"
                                            class="button"
                                            data-ppnotif-shortcode-copy="<?php echo esc_attr($item['code']); ?>"
                                            aria-label="<?php
                                            echo esc_attr(
                                                sprintf(
                                                    /* translators: %s: shortcode. */
                                                    __('Copy %s', 'publishpress'),
                                                    $item['code']
                                                )
                                            );
                                            ?>"
                                        >
                                            <?php echo esc_html($context['labels']['copy']); ?>
                                        </button>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <div class="ppnotif-shortcode-browser__empty" hidden>
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <p><?php esc_html_e('No shortcodes found.', 'publishpress'); ?></p>
            </div>
        </div>
    </div>
</div>
