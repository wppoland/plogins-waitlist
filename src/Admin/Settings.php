<?php

declare(strict_types=1);

namespace Waitlist\Admin;

defined('ABSPATH') || exit;

use Waitlist\Contract\HasHooks;

/**
 * Admin settings page registered under the WooCommerce menu.
 *
 * Stores settings in the `restock_settings` option (array).
 */
final class Settings implements HasHooks
{
    private const OPTION = 'restock_settings';
    private const PAGE   = 'restock-settings';
    private const SECTION_GENERAL = 'restock_general';
    private const SECTION_DISPLAY = 'restock_display';
    private const SECTION_FORM    = 'restock_form';
    private const SECTION_MESSAGES = 'restock_messages';
    private const SECTION_EMAIL   = 'restock_email';
    private const SECTION_INTEGRATIONS = 'restock_integrations';

    private ?ProUpsell $proUpsell = null;

    private function proUpsell(): ProUpsell
    {
        return $this->proUpsell ??= new ProUpsell();
    }

    public function registerHooks(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_filter('plugin_action_links_' . plugin_basename(\Waitlist\PLUGIN_FILE), [$this, 'actionLinks']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
        // options.php checks manage_options unless the group says otherwise.
        add_filter('option_page_capability_' . self::PAGE, static fn (): string => 'manage_woocommerce');
        $this->proUpsell()->registerHooks();
    }

    public function addMenuPage(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Plogins Waitlist', 'plogins-waitlist'),
            __('Waitlist', 'plogins-waitlist'),
            'manage_woocommerce',
            self::PAGE,
            [$this, 'renderPage'],
        );
    }

    /**
     * Shortcuts to the plugin's screens on the Plugins list.
     *
     * @param array<int|string, string> $links
     * @return array<int|string, string>
     */
    public function actionLinks(array $links): array
    {
        array_unshift(
            $links,
            sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin.php?page=' . self::PAGE)), esc_html__('Settings', 'plogins-waitlist')),
            sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin.php?page=restock-subscribers')), esc_html__('Subscribers', 'plogins-waitlist')),
            sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin.php?page=wc-settings&tab=email&section=' . strtolower(\Waitlist\Email\RestockEmail::KEY))), esc_html__('Back in stock (Waitlist)', 'plogins-waitlist')),
        );

        return $links;
    }

    public function registerSettings(): void
    {
        register_setting(
            self::PAGE,
            self::OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize'],
            ],
        );

        // ── General ──────────────────────────────────────────────────────────
        add_settings_section(
            self::SECTION_GENERAL,
            __('General', 'plogins-waitlist'),
            '__return_false',
            self::PAGE,
        );

        add_settings_field(
            'allow_guests',
            __('Allow guest subscriptions', 'plogins-waitlist'),
            [$this, 'renderCheckbox'],
            self::PAGE,
            self::SECTION_GENERAL,
            [
                'id'    => 'allow_guests',
                'label' => __('Allow visitors who are not logged in to subscribe.', 'plogins-waitlist'),
                'help'  => __('When on, anyone can join the waitlist by entering their email. When off, only logged-in customers can subscribe and guests see your "login required" message instead. Turn off to keep your list tied to real accounts.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'show_on_single',
            __('Show form on product page', 'plogins-waitlist'),
            [$this, 'renderCheckbox'],
            self::PAGE,
            self::SECTION_GENERAL,
            [
                'id'    => 'show_on_single',
                'label' => __('Display the waitlist form on single product pages.', 'plogins-waitlist'),
                'help'  => __('Automatically shows the form on each product page when that product is out of stock or on backorder. On variable products, the form appears after the shopper selects an unavailable variation. Turn off only if you place the form yourself with the [restock_waitlist] shortcode.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'show_in_account',
            __('My Account waitlists', 'plogins-waitlist'),
            [$this, 'renderCheckbox'],
            self::PAGE,
            self::SECTION_GENERAL,
            [
                'id'    => 'show_in_account',
                'label' => __('Show a Waitlists tab in WooCommerce My Account.', 'plogins-waitlist'),
                'help'  => __('Logged-in customers can review active waitlists and leave a list from My Account. After enabling, visit Settings > Permalinks and click Save once if the tab returns a 404.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'show_social_proof',
            __('Show "people waiting" count', 'plogins-waitlist'),
            [$this, 'renderCheckbox'],
            self::PAGE,
            self::SECTION_GENERAL,
            [
                'id'    => 'show_social_proof',
                'label' => __('Show how many shoppers are already on the waitlist.', 'plogins-waitlist'),
                'help'  => __('Displays a short social-proof line above the form (for example, "12 shoppers are already waiting for this item.") when at least one person is waiting. A higher count reassures shoppers the product is in demand and worth waiting for.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'social_proof_text',
            __('"People waiting" text', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_GENERAL,
            [
                'id'          => 'social_proof_text',
                'placeholder' => __('{count} shoppers are already waiting for this item.', 'plogins-waitlist'),
                'description' => __('Use {count} for the number. Leave blank for the built-in wording (handles singular/plural automatically).', 'plogins-waitlist'),
                'help'        => __('Only shown when "people waiting" count is on and at least one shopper is waiting.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'account_menu_label',
            __('My Account menu label', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_GENERAL,
            [
                'id'          => 'account_menu_label',
                'placeholder' => __('Waitlists', 'plogins-waitlist'),
                'description' => __('Label for the My Account menu item.', 'plogins-waitlist'),
                'help'        => __('Wording of the menu item customers click in My Account to see the products they are waiting for. Only shown when "My Account waitlists" is on. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        // ── Display ─────────────────────────────────────────────────────────
        add_settings_section(
            self::SECTION_DISPLAY,
            __('Heading & intro', 'plogins-waitlist'),
            static function (): void {
                echo '<p>' . esc_html__(
                    'Optional heading and introductory text shown above the waitlist form.',
                    'plogins-waitlist',
                ) . '</p>';
            },
            self::PAGE,
        );

        add_settings_field(
            'show_title',
            __('Show heading', 'plogins-waitlist'),
            [$this, 'renderCheckbox'],
            self::PAGE,
            self::SECTION_DISPLAY,
            [
                'id'    => 'show_title',
                'label' => __('Display a heading above the form.', 'plogins-waitlist'),
                'help'  => __('Shows the heading text (set below) above the form, for example "Notify me when available". Hide it for a more compact form.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'title',
            __('Heading text', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_DISPLAY,
            [
                'id'          => 'title',
                'placeholder' => __('Notify me when available', 'plogins-waitlist'),
                'help'        => __('The heading shown above the form (only when "Show heading" is on). Keep it short and reassuring. Leave blank to use the placeholder shown here.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'show_intro',
            __('Show intro text', 'plogins-waitlist'),
            [$this, 'renderCheckbox'],
            self::PAGE,
            self::SECTION_DISPLAY,
            [
                'id'    => 'show_intro',
                'label' => __('Display intro text above the form.', 'plogins-waitlist'),
                'help'  => __('Shows a short paragraph (set below) between the heading and the form to explain what subscribers will receive.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'intro_text',
            __('Intro text', 'plogins-waitlist'),
            [$this, 'renderTextarea'],
            self::PAGE,
            self::SECTION_DISPLAY,
            [
                'id'          => 'intro_text',
                'placeholder' => __('Leave your email and we will let you know the moment this product is back.', 'plogins-waitlist'),
                'help'        => __('Introductory sentence shown above the form (only when "Show intro text" is on). Use it to set expectations, e.g. one email, no spam. Leave blank to use the placeholder shown here.', 'plogins-waitlist'),
            ],
        );

        // ── Form labels ───────────────────────────────────────────────────────
        add_settings_section(
            self::SECTION_FORM,
            __('Form labels', 'plogins-waitlist'),
            '__return_false',
            self::PAGE,
        );

        add_settings_field(
            'email_label',
            __('Email field label', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_FORM,
            [
                'id'          => 'email_label',
                'placeholder' => __('Email address', 'plogins-waitlist'),
                'help'        => __('Accessible label for the email field, read out by screen readers. It is visually hidden on the form but important for accessibility. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'email_placeholder',
            __('Email field placeholder', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_FORM,
            [
                'id'          => 'email_placeholder',
                'placeholder' => __('Your email address', 'plogins-waitlist'),
                'help'        => __('Greyed-out hint shown inside the empty email field. It disappears as soon as the shopper types. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'privacy_label',
            __('Consent checkbox label', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_FORM,
            [
                'id'          => 'privacy_label',
                'placeholder' => __('I consent to receiving back-in-stock notifications.', 'plogins-waitlist'),
                'help'        => __('Text next to the required consent checkbox. Shoppers must tick it before they can subscribe, so word it clearly for GDPR/marketing-consent compliance. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'button_text',
            __('Button text', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_FORM,
            [
                'id'          => 'button_text',
                'placeholder' => __('Join Waitlist', 'plogins-waitlist'),
                'help'        => __('Label on the submit button. An action-oriented phrase such as "Notify me" or "Join Waitlist" works best. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'variation_prompt_text',
            __('Variable product prompt', 'plogins-waitlist'),
            [$this, 'renderTextarea'],
            self::PAGE,
            self::SECTION_FORM,
            [
                'id'          => 'variation_prompt_text',
                'placeholder' => __('Select options above, then join the waitlist when that variation is unavailable.', 'plogins-waitlist'),
                'description' => __('Shown above the form on variable products.', 'plogins-waitlist'),
                'help'        => __('Guidance shown above the form on variable products, telling shoppers to pick a variation first. The form then appears once they choose an unavailable one. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        // ── Messages ────────────────────────────────────────────────────────
        add_settings_section(
            self::SECTION_MESSAGES,
            __('Form messages', 'plogins-waitlist'),
            static function (): void {
                echo '<p>' . esc_html__(
                    'Messages shown to shoppers after they submit the form. Leave blank to use the built-in defaults.',
                    'plogins-waitlist',
                ) . '</p>';
            },
            self::PAGE,
        );

        add_settings_field(
            'success_text',
            __('Success message', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_MESSAGES,
            [
                'id'          => 'success_text',
                'placeholder' => __('Thank you. You have been added to the waitlist.', 'plogins-waitlist'),
                'help'        => __('Confirmation shown after a shopper successfully joins the waitlist. Reassure them you will email when the item returns. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'invalid_email_text',
            __('Invalid email message', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_MESSAGES,
            [
                'id'          => 'invalid_email_text',
                'placeholder' => __('Provide a valid email address.', 'plogins-waitlist'),
                'help'        => __('Error shown when the entered email address is missing or malformed. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'privacy_error_text',
            __('Missing consent message', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_MESSAGES,
            [
                'id'          => 'privacy_error_text',
                'placeholder' => __('You must accept the consent for email contact.', 'plogins-waitlist'),
                'help'        => __('Error shown when a shopper submits without ticking the consent checkbox. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'login_required_text',
            __('Login required message', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_MESSAGES,
            [
                'id'          => 'login_required_text',
                'placeholder' => __('Login to join the waitlist.', 'plogins-waitlist'),
                'description' => __('Shown when guest subscriptions are disabled and the visitor is not logged in.', 'plogins-waitlist'),
                'help'        => __('Only relevant when "Allow guest subscriptions" is off. Tell visitors they need an account, ideally with a link to your login page. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'variation_required_text',
            __('Variation required message', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_MESSAGES,
            [
                'id'          => 'variation_required_text',
                'placeholder' => __('Select product options before joining the waitlist.', 'plogins-waitlist'),
                'help'        => __('Error shown when a shopper tries to subscribe without choosing a variation on variable products. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'unsubscribe_success_text',
            __('Unsubscribe success message', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_MESSAGES,
            [
                'id'          => 'unsubscribe_success_text',
                'placeholder' => __('You have been removed from this waitlist.', 'plogins-waitlist'),
                'help'        => __('Confirmation shown after a shopper leaves a waitlist from My Account or from the link in the back-in-stock email. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        // ── Email ─────────────────────────────────────────────────────────────
        add_settings_section(
            self::SECTION_EMAIL,
            __('Notification email', 'plogins-waitlist'),
            static function (): void {
                echo '<p>' . esc_html__(
                    'These texts are used when a product comes back in stock and subscribers are notified. The email itself (heading, subject, layout, plain text or HTML, on or off) is edited under WooCommerce > Settings > Emails > Back in stock (Waitlist); a subject saved there replaces the one here.',
                    'plogins-waitlist',
                ) . '</p>';
            },
            self::PAGE,
        );

        add_settings_field(
            'notify_subject',
            __('Email subject', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_EMAIL,
            [
                'id'          => 'notify_subject',
                'placeholder' => __('Product back in stock - {product_name}', 'plogins-waitlist'),
                'description' => __('Use {product_name} as a placeholder for the product title.', 'plogins-waitlist'),
                'help'        => __('Subject line of the email sent to subscribers when the product is restocked. Include {product_name} so each email names the exact product. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'notify_intro_text',
            __('Email intro text', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_EMAIL,
            [
                'id'          => 'notify_intro_text',
                'placeholder' => __('Product {product_name} is back in stock.', 'plogins-waitlist'),
                'description' => __('Use {product_name} as a placeholder for the product title.', 'plogins-waitlist'),
                'help'        => __('First line of the notification email body. The product link is added automatically on the next line. Use {product_name} to name the product. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        add_settings_field(
            'notify_outro_text',
            __('Email closing text', 'plogins-waitlist'),
            [$this, 'renderText'],
            self::PAGE,
            self::SECTION_EMAIL,
            [
                'id'          => 'notify_outro_text',
                'placeholder' => __('You asked to hear when this product is back. To stop these emails, use the link to leave the waitlist.', 'plogins-waitlist'),
                'help'        => __('Closing line of the notification email, shown after the product link. A good place for a brief reassurance or sign-off. Leave blank to use the default.', 'plogins-waitlist'),
            ],
        );

        // ── Ecosystem Integrations ───────────────────────────────────────────
        add_settings_section(
            self::SECTION_INTEGRATIONS,
            __('Ecosystem integrations', 'plogins-waitlist'),
            static function (): void {
                echo '<p>' . esc_html__(
                    'Connect companion plugins from the Plogins family.',
                    'plogins-waitlist',
                ) . '</p>';
            },
            self::PAGE,
        );

        add_settings_field(
            'integration_shortlist',
            __('Shortlist (Wishlist)', 'plogins-waitlist'),
            static function (): void {
                if (class_exists('\Shortlist\Plugin')) {
                    echo '<p class="description" style="color:#007017;font-weight:600;">' . esc_html__(
                        'Shortlist is active. Its wishlist can show this waitlist form on out-of-stock items, switched in the Shortlist settings under Ecosystem integrations. Variable products link to their page, where the variation is picked.',
                        'plogins-waitlist',
                    ) . '</p>';
                } else {
                    $name = 'Shortlist - Wishlist for WooCommerce';
                    echo '<p class="description">' . sprintf(
                        /* translators: %s: partner plugin name, linked to its search on the Add Plugins screen. */
                        esc_html__('Install %s to let customers save products and join the waitlist for out-of-stock ones straight from their wishlist.', 'plogins-waitlist'),
                        '<a href="' . esc_url(admin_url('plugin-install.php?s=' . rawurlencode($name) . '&tab=search&type=term')) . '">' . esc_html($name) . '</a>'
                    ) . '</p>';
                }
            },
            self::PAGE,
            self::SECTION_INTEGRATIONS,
        );

        add_settings_field(
            'integration_preorder',
            __('Rezervo (Pre-Orders)', 'plogins-waitlist'),
            static function (): void {
                if (class_exists('\Preorder\Plugin')) {
                    echo '<p class="description" style="color:#007017;font-weight:600;">' . esc_html__(
                        'Rezervo is active. Out-of-stock items can accept pre-orders while products not eligible for pre-order offer the back-in-stock waitlist.',
                        'plogins-waitlist',
                    ) . '</p>';
                } else {
                    $name = 'Rezervo - Pre-Orders for WooCommerce';
                    echo '<p class="description">' . sprintf(
                        /* translators: %s: partner plugin name, linked to its search on the Add Plugins screen. */
                        esc_html__('Install %s to let customers pre-order upcoming or out-of-stock products directly, complementing waitlist notifications.', 'plogins-waitlist'),
                        '<a href="' . esc_url(admin_url('plugin-install.php?s=' . rawurlencode($name) . '&tab=search&type=term')) . '">' . esc_html($name) . '</a>'
                    ) . '</p>';
                }
            },
            self::PAGE,
            self::SECTION_INTEGRATIONS,
        );
    }

    public function renderPage(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }
        ?>
        <div class="wrap restock-admin">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <?php $this->proUpsell()->banner(); ?>

            <p class="restock-admin__lead">
                <?php esc_html_e('Configure the back-in-stock waitlist form that appears on out-of-stock products. Hover or focus the ? icons for guidance on each option. Empty text fields fall back to sensible built-in defaults.', 'plogins-waitlist'); ?>
            </p>
            <div class="restock-cols">
            <form method="post" action="options.php">
                <?php
                settings_fields(self::PAGE);
                do_settings_sections(self::PAGE);
                submit_button();
                ?>
            </form>

                <?php $this->proUpsell()->aside(); ?>
            </div>

            <?php
            $this->renderCompanionCard();
            $this->proUpsell()->cards();
            ?>
        </div>
        <?php
    }

    /**
     * Cross-recommendation card for sister plugins (Rezervo - Pre-Orders).
     * Strictly scoped to the Waitlist settings screen per WordPress.org Guideline 11.
     */
    private function renderCompanionCard(): void
    {
        $isPreorderActive = defined('\\Preorder\\VERSION') || (function_exists('is_plugin_active') && (is_plugin_active('preorder/rezervo.php') || is_plugin_active('rezervo/rezervo.php')));

        ?>
        <div class="card" style="max-width: 800px; margin-top: 24px; padding: 18px 22px;">
            <h2 class="title" style="margin-top: 0; font-size: 15px;"><?php echo esc_html__('Complementary integration: Rezervo - Pre-Orders for WooCommerce', 'plogins-waitlist'); ?></h2>
            <p style="color: #50575e; line-height: 1.5;">
                <?php echo esc_html__('Pair back in stock waitlists with pre-orders to collect advance purchases when items have confirmed arrival dates instead of making customers wait.', 'plogins-waitlist'); ?>
            </p>
            <?php if ($isPreorderActive) : ?>
                <p style="color: #007017; font-weight: 600; margin-bottom: 0;">
                    <span class="dashicons dashicons-yes-alt" style="vertical-align: text-bottom;"></span>
                    <?php echo esc_html__('Rezervo is active.', 'plogins-waitlist'); ?>
                </p>
            <?php else : ?>
                <p style="margin-bottom: 0;">
                    <a href="<?php echo esc_url(admin_url('plugin-install.php?s=' . rawurlencode('Rezervo - Pre-Orders for WooCommerce') . '&tab=search&type=term')); ?>" class="button button-secondary">
                        <?php echo esc_html__('Explore Rezervo Pre-Orders', 'plogins-waitlist'); ?> &rarr;
                    </a>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Builds an accessible inline-help affordance: a "?" button whose tooltip
     * text is wired to it via aria-describedby and exposed as role="tooltip".
     * Usable on hover and keyboard focus; the help text is always read out by
     * screen readers even without JavaScript.
     */
    private function helpIcon(string $id, string $text): string
    {
        if ($text === '') {
            return '';
        }

        $bubbleId = 'restock-help-' . $id;

        return sprintf(
            '<button type="button" class="restock-help" aria-describedby="%1$s" aria-expanded="false">'
            . '<span aria-hidden="true">?</span>'
            . '<span class="screen-reader-text">%2$s</span>'
            . '<span class="restock-help__bubble" id="%1$s" role="tooltip">%3$s</span>'
            . '</button>',
            esc_attr($bubbleId),
            /* translators: accessible name for the inline-help button. */
            esc_html__('More information', 'plogins-waitlist'),
            esc_html($text),
        );
    }

    /**
     * Renders a text input for a settings field.
     *
     * @param array<string, string> $args
     */
    public function renderText(array $args): void
    {
        $options = (array) get_option(self::OPTION, []);
        $id      = $args['id'] ?? '';
        $value   = isset($options[$id]) ? (string) $options[$id] : '';
        $placeholder = $args['placeholder'] ?? '';
        $description = $args['description'] ?? '';

        printf(
            '<input type="text" id="%1$s" name="%2$s[%1$s]" value="%3$s" placeholder="%4$s" class="regular-text" />',
            esc_attr($id),
            esc_attr(self::OPTION),
            esc_attr($value),
            esc_attr($placeholder),
        );

        // Help icon is pre-escaped HTML built by helpIcon().
        echo $this->helpIcon($id, $args['help'] ?? ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        if ($description !== '') {
            printf('<p class="description">%s</p>', esc_html($description));
        }
    }

    /**
     * Renders a textarea for a settings field.
     *
     * @param array<string, string> $args
     */
    public function renderTextarea(array $args): void
    {
        $options     = (array) get_option(self::OPTION, []);
        $id          = $args['id'] ?? '';
        $value       = isset($options[$id]) ? (string) $options[$id] : '';
        $placeholder = $args['placeholder'] ?? '';
        $description = $args['description'] ?? '';

        printf(
            '<textarea id="%1$s" name="%2$s[%1$s]" placeholder="%4$s" class="large-text" rows="2">%3$s</textarea>',
            esc_attr($id),
            esc_attr(self::OPTION),
            esc_textarea($value),
            esc_attr($placeholder),
        );

        // Help icon is pre-escaped HTML built by helpIcon().
        echo $this->helpIcon($id, $args['help'] ?? ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        if ($description !== '') {
            printf('<p class="description">%s</p>', esc_html($description));
        }
    }

    /**
     * Renders a checkbox for a settings field.
     *
     * @param array<string, string> $args
     */
    public function renderCheckbox(array $args): void
    {
        $options = (array) get_option(self::OPTION, []);
        $id      = $args['id'] ?? '';
        $default = in_array($id, ['allow_guests', 'show_on_single', 'show_in_account', 'show_social_proof'], true);
        $checked = isset($options[$id]) ? (bool) $options[$id] : $default;
        $label   = $args['label'] ?? '';

        printf(
            '<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s[%1$s]" value="1" %3$s /> %4$s</label>',
            esc_attr($id),
            esc_attr(self::OPTION),
            checked($checked, true, false),
            esc_html($label),
        );

        // Help icon is pre-escaped HTML built by helpIcon().
        echo $this->helpIcon($id, $args['help'] ?? ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Sanitizes and coerces the incoming POST values before they are saved.
     *
     * @param mixed $raw
     * @return array<string, mixed>
     */
    public function sanitize(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $clean = [
            // General.
            'allow_guests'        => ! empty($raw['allow_guests']),
            'show_on_single'      => ! empty($raw['show_on_single']),
            'show_in_account'     => ! empty($raw['show_in_account']),
            'show_social_proof'   => ! empty($raw['show_social_proof']),
            'social_proof_text'   => sanitize_text_field((string) ($raw['social_proof_text'] ?? '')),
            'account_menu_label'   => sanitize_text_field((string) ($raw['account_menu_label'] ?? '')),
            // Display.
            'show_title'          => ! empty($raw['show_title']),
            'title'               => sanitize_text_field((string) ($raw['title'] ?? '')),
            'show_intro'          => ! empty($raw['show_intro']),
            'intro_text'          => sanitize_textarea_field((string) ($raw['intro_text'] ?? '')),
            // Form labels.
            'email_label'         => sanitize_text_field((string) ($raw['email_label'] ?? '')),
            'email_placeholder'   => sanitize_text_field((string) ($raw['email_placeholder'] ?? '')),
            'privacy_label'       => sanitize_text_field((string) ($raw['privacy_label'] ?? '')),
            'button_text'         => sanitize_text_field((string) ($raw['button_text'] ?? '')),
            'variation_prompt_text' => sanitize_textarea_field((string) ($raw['variation_prompt_text'] ?? '')),
            // Form messages (consumed by the WaitlistEngine AJAX handler).
            'success_text'        => sanitize_text_field((string) ($raw['success_text'] ?? '')),
            'invalid_email_text'  => sanitize_text_field((string) ($raw['invalid_email_text'] ?? '')),
            'privacy_error_text'  => sanitize_text_field((string) ($raw['privacy_error_text'] ?? '')),
            'login_required_text' => sanitize_text_field((string) ($raw['login_required_text'] ?? '')),
            'variation_required_text' => sanitize_text_field((string) ($raw['variation_required_text'] ?? '')),
            'unsubscribe_success_text' => sanitize_text_field((string) ($raw['unsubscribe_success_text'] ?? '')),
            // Email.
            'notify_subject'      => sanitize_text_field((string) ($raw['notify_subject'] ?? '')),
            'notify_intro_text'   => sanitize_text_field((string) ($raw['notify_intro_text'] ?? '')),
            'notify_outro_text'   => sanitize_text_field((string) ($raw['notify_outro_text'] ?? '')),
        ];

        // Drop empty optional text fields so the engine and template fall back to
        // their built-in defaults (their lookups use `?? $default`, which only
        // triggers on a missing key, not on an empty string).
        foreach ($clean as $key => $value) {
            if (! in_array($key, ['allow_guests', 'show_on_single', 'show_in_account', 'show_title', 'show_intro'], true) && $value === '') {
                unset($clean[$key]);
            }
        }

        return $clean;
    }

    /**
     * Adds a pointer to the plugin's privacy notice to the Privacy Policy guide.
     */
    public function addPrivacyPolicyContent(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            'Waitlist - Back in Stock for WooCommerce',
            wp_kses_post(wpautop(sprintf(
                /* translators: %s: link to the privacy notice */
                __('What this plugin stores and sends is described at %s.', 'plogins-waitlist'),
                '<a href="https://plogins.com/plogins-waitlist/privacy/">plogins.com/plogins-waitlist/privacy/</a>',
            ))),
        );
    }
}
