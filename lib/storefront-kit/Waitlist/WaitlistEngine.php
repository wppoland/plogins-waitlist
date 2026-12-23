<?php

declare(strict_types=1);

namespace Waitlist\Vendor\StorefrontKit\Waitlist;

use Waitlist\Vendor\StorefrontKit\Support\Formatter;

final class WaitlistEngine
{
    /**
     * Cron hook that sends one batch of restock notifications.
     *
     * Public so the plugin's deactivation hook can unschedule it: an event
     * whose hook nothing listens to still wakes on every request.
     */
    public const NOTIFY_HOOK = 'plogins_waitlist_notify_batch';

    /** Action Scheduler group for the batches, so they can be listed and cleared together. */
    public const NOTIFY_GROUP = 'plogins-waitlist';

    /**
     * Subscribers emailed per batch. Filterable with
     * `plogins_waitlist_notify_batch_size`.
     */
    private const NOTIFY_BATCH_SIZE = 50;

    /**
     * Seconds to wait before retrying a batch that could not run.
     */
    private const NOTIFY_RETRY_DELAY = 300;

    /**
     * How many times a batch that could not run is retried before the drain is
     * abandoned.
     */
    private const NOTIFY_MAX_RETRIES = 3;

    /**
     * @param \Closure(): bool $isEnabled
     * @param \Closure(): array<string, mixed> $settings
     * @param \Closure(string, array<string, mixed>): void $renderTemplate
     * @param array<string, string> $defaultMessages
     * @param (\Closure(int, string, \WC_Product, int): bool)|null $sendNotification
     *        Sends one restock mail (subscription id, email, restocked product,
     *        product the signup was made on). Null keeps the plain wp_mail().
     */
    public function __construct(
        private readonly WaitlistRepository $repository,
        private readonly string $ajaxAction,
        private readonly string $nonceAction,
        private readonly string $scriptObjectName,
        private readonly string $assetHandle,
        private readonly string $styleUrl,
        private readonly string $scriptUrl,
        private readonly string $version,
        private readonly string $templateName,
        private readonly array $defaultMessages,
        private readonly \Closure $isEnabled,
        private readonly \Closure $settings,
        private readonly \Closure $renderTemplate,
        private readonly ?\Closure $sendNotification = null,
    ) {
    }

    public function registerHooks(): void
    {
        add_action('woocommerce_single_product_summary', [$this, 'renderForm'], 32);
        add_action('wp_ajax_' . $this->ajaxAction, [$this, 'handleSubscribe']);
        add_action('wp_ajax_nopriv_' . $this->ajaxAction, [$this, 'handleSubscribe']);
        add_action('woocommerce_product_set_stock_status', [$this, 'notifySubscribers'], 10, 3);
        // WooCommerce fires a different action for variations, and a signup made
        // on a variation is stored against that variation id, so without this the
        // people waiting for one size never hear that it came back.
        add_action('woocommerce_variation_set_stock_status', [$this, 'notifySubscribers'], 10, 3);
        add_action(self::NOTIFY_HOOK, [$this, 'runNotifyBatch'], 10, 5);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('woocommerce_available_variation', [$this, 'flagVariation'], 10, 3);
    }

    /**
     * Tell the storefront script whether a variation takes signups, using the
     * same rule the AJAX handler applies.
     *
     * The script used to decide this itself by looking for "out of stock" in
     * the variation's availability text. That text is translated, so on a
     * store in any other language the form never appeared for an unavailable
     * variation, and a variation on backorder never showed it either while the
     * handler would have accepted the signup.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function flagVariation(array $data, \WC_Product $product, \WC_Product $variation): array
    {
        $data['restock_waitlistable'] = $this->acceptsSubscriptions($variation);

        return $data;
    }

    public function enqueueAssets(): void
    {
        if (! is_product()) {
            return;
        }

        $this->enqueueFormAssets();
    }

    /**
     * Load the form's script and style on any page that prints the form.
     *
     * Public because the shortcode (and the Elementor widget, which renders the
     * shortcode) can put the form on a page that is not a product page, where
     * enqueueAssets() loads nothing. Without the script the form fell back to a
     * plain GET submit that reloaded the page, signed nobody up and put the
     * shopper's email address in the URL.
     */
    public function enqueueFormAssets(): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        wp_enqueue_style($this->assetHandle, $this->styleUrl, [], $this->version);
        wp_enqueue_script($this->assetHandle, $this->scriptUrl, [], $this->version, [
            'in_footer' => true,
            'strategy' => 'defer',
        ]);

        wp_localize_script($this->assetHandle, $this->scriptObjectName, [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'action' => $this->ajaxAction,
            'nonce' => wp_create_nonce($this->nonceAction),
            'errorText' => $this->defaultMessage('generic_error'),
        ]);
    }

    public function renderForm(): void
    {
        global $product;

        if (! $product instanceof \WC_Product || ! $this->shouldRenderForProduct($product)) {
            return;
        }

        ($this->renderTemplate)($this->templateName, [
            'product' => $product,
            'settings' => $this->getSettings(),
            'email' => is_user_logged_in() ? wp_get_current_user()->user_email : '',
        ]);
    }

    public function handleSubscribe(): void
    {
        check_ajax_referer($this->nonceAction, 'nonce');

        $productId = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        $email = isset($_POST['email']) ? sanitize_email((string) wp_unslash($_POST['email'])) : '';
        $privacy = isset($_POST['privacy']) ? sanitize_text_field((string) wp_unslash($_POST['privacy'])) : '';
        $product = wc_get_product($productId);

        if (! $product instanceof \WC_Product) {
            wp_send_json_error(['message' => (string) ($this->getSettings()['product_not_found_text'] ?? $this->defaultMessage('product_not_found'))], 404);
        }

        if ($product->is_type('variable')) {
            wp_send_json_error(['message' => (string) ($this->getSettings()['variation_required_text'] ?? $this->defaultMessage('variation_required'))], 422);
        }

        // wc_get_product() loads drafts and private products too. A signup for
        // one would later mail its name and link to whatever address was sent.
        if (! $this->isPublic($product) || ! $this->acceptsSubscriptions($product)) {
            wp_send_json_error(['message' => (string) ($this->getSettings()['disabled_text'] ?? $this->defaultMessage('disabled'))], 400);
        }

        if ($email === '' || ! is_email($email)) {
            wp_send_json_error(['message' => (string) ($this->getSettings()['invalid_email_text'] ?? $this->defaultMessage('invalid_email'))], 422);
        }

        if ($privacy !== '1') {
            wp_send_json_error(['message' => (string) ($this->getSettings()['privacy_error_text'] ?? $this->defaultMessage('privacy_error'))], 422);
        }

        if (! ($this->getSettings()['allow_guests'] ?? true) && ! is_user_logged_in()) {
            wp_send_json_error(['message' => (string) ($this->getSettings()['login_required_text'] ?? $this->defaultMessage('login_required'))], 403);
        }

        // Signups over the cap get the same success reply with nothing stored,
        // so the cap cannot be used to tell which addresses are already listed.
        if (! $this->signupThrottled($email)) {
            $this->repository->subscribe($productId, $email, get_current_user_id() ?: null);
        }

        wp_send_json_success([
            'message' => (string) ($this->getSettings()['success_text'] ?? $this->defaultMessage('success')),
        ]);
    }

    /**
     * Counts a signup against a per-IP cap (10 an hour, IPv6 grouped by /64)
     * and a per-address cap (5 a day). True once either cap is reached.
     * Shop managers are exempt. A customer signing up their own account address
     * gets a per-account cap (30 a day) instead, because WordPress does not
     * verify that address and anyone can usually register an account.
     */
    private function signupThrottled(string $email): bool
    {
        if (current_user_can('manage_woocommerce')) {
            return false;
        }

        if (is_user_logged_in() && strcasecmp($email, (string) wp_get_current_user()->user_email) === 0) {
            $caps = [$this->ajaxAction . '_u_' . get_current_user_id() => [30, DAY_IN_SECONDS]];
        } else {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '';
            $packed = $ip !== '' ? @inet_pton($ip) : false;
            if (is_string($packed) && strlen($packed) === 16) {
                $ip = bin2hex(substr($packed, 0, 8));
            }
            $caps = [
                $this->ajaxAction . '_ip_' . md5($ip) => [10, HOUR_IN_SECONDS],
                $this->ajaxAction . '_em_' . md5(strtolower($email)) => [5, DAY_IN_SECONDS],
            ];
        }

        $throttled = false;
        foreach ($caps as $key => [$limit, $ttl]) {
            $count = (int) get_transient($key);
            if ($count >= $limit) {
                $throttled = true;
                continue;
            }
            set_transient($key, $count + 1, $ttl);
        }

        return $throttled;
    }

    /**
     * A restock queues the mailing, it does not send it.
     *
     * This runs inside whatever request changed the stock (a product save, a
     * REST call, an order going through), and a product with thousands of
     * people waiting used to hold that request open for one wp_mail() per
     * subscriber. The work is handed to WP-Cron and walked in batches instead.
     *
     * `plogins_waitlist_should_notify` decides whether a restock mails anyone
     * at all. It exists so an add-on can apply its own rule (Plogins Waitlist
     * PRO filters by product category through it) without removing this
     * callback and sending the mail itself, which is what PRO used to do and
     * what put every waiting shopper back inside the stock-change request.
     * Returning false skips the mailing and leaves the rows pending.
     */
    public function notifySubscribers(int $productId, string $stockStatus, \WC_Product $product): void
    {
        if (! $this->isEnabled() || $stockStatus !== 'instock') {
            return;
        }

        if (! apply_filters('plogins_waitlist_should_notify', true, $productId, $product)) {
            return;
        }

        $targetProductIds = [$productId];
        $parentId = $product->get_parent_id();

        if ($parentId > 0 && ! in_array($parentId, $targetProductIds, true)) {
            $targetProductIds[] = $parentId;
        }

        foreach ($targetProductIds as $targetProductId) {
            $this->scheduleNotifyBatch($productId, $targetProductId, '', 0);
        }
    }

    /**
     * Email one batch of the people waiting, then queue the next one.
     *
     * ponytail: one batch per queued action, so a very large waitlist drains
     * over several runs rather than in one request.
     */
    public function runNotifyBatch(int $productId, int $targetProductId, string $afterCreatedAt = '', int $afterId = 0, int $attempt = 0): void
    {
        $product = $this->isEnabled() ? wc_get_product($productId) : null;

        if (! $product instanceof \WC_Product) {
            // The waitlist was switched off part-way through, or the product is
            // not resolvable on this tick. Returning here used to end the drain
            // for good, leaving the front of the list mailed and the rest both
            // unmailed and still pending. The same cursor is retried a few
            // times first; a product that stays gone ends the drain, because
            // its notification has nothing to say.
            if ($attempt < self::NOTIFY_MAX_RETRIES) {
                $this->scheduleNotifyBatch($productId, $targetProductId, $afterCreatedAt, $afterId, $attempt + 1, self::NOTIFY_RETRY_DELAY);
            }

            return;
        }

        $batchSize = $this->notifyBatchSize();
        $processed = 0;
        $cursorCreatedAt = $afterCreatedAt;
        $cursorId = $afterId;

        foreach ($this->repository->findPendingBatch($targetProductId, $batchSize, $afterCreatedAt, $afterId) as $subscription) {
            ++$processed;
            $cursorCreatedAt = $subscription->createdAt->format('Y-m-d H:i:s');
            $cursorId = (int) $subscription->id;

            if ($this->send((int) $subscription->id, (string) $subscription->email, $product, $targetProductId)) {
                $this->repository->markNotified($subscription->id);
            }
        }

        if ($processed >= $batchSize) {
            $this->scheduleNotifyBatch($productId, $targetProductId, $cursorCreatedAt, $cursorId);
        }
    }

    private function send(int $subscriptionId, string $email, \WC_Product $product, int $targetProductId): bool
    {
        if ($this->sendNotification !== null) {
            return (bool) ($this->sendNotification)($subscriptionId, $email, $product, $targetProductId);
        }

        $subject = Formatter::interpolate(
            (string) ($this->getSettings()['notify_subject'] ?? $this->defaultMessage('notify_subject')),
            ['product_name' => $product->get_name()],
        );

        $message = sprintf(
            "%s\n\n%s\n%s",
            str_replace('{product_name}', $product->get_name(), (string) ($this->getSettings()['notify_intro_text'] ?? $this->defaultMessage('notify_intro'))),
            get_permalink($targetProductId),
            (string) ($this->getSettings()['notify_outro_text'] ?? $this->defaultMessage('notify_outro')),
        );

        return wp_mail($email, $subject, $message);
    }

    /**
     * Queue one batch on Action Scheduler, or on WP-Cron when it is not there.
     *
     * Action Scheduler ships with WooCommerce and shows each batch with its
     * log under WooCommerce > Status > Scheduled Actions. Its store is ready only once `action_scheduler_init`
     * has fired; a stock change before that (or a site without WooCommerce's
     * copy loaded) falls back to WP-Cron, which runs the same callback with the
     * same positional arguments.
     */
    private function scheduleNotifyBatch(int $productId, int $targetProductId, string $afterCreatedAt, int $afterId, int $attempt = 0, int $delay = 0): void
    {
        $args = [$productId, $targetProductId, $afterCreatedAt, $afterId, $attempt];

        if (function_exists('as_schedule_single_action') && did_action('action_scheduler_init') > 0) {
            as_schedule_single_action(time() + $delay, self::NOTIFY_HOOK, $args, self::NOTIFY_GROUP);

            return;
        }

        wp_schedule_single_event(time() + $delay, self::NOTIFY_HOOK, $args);
    }

    private function notifyBatchSize(): int
    {
        /** @var int|numeric-string $size */
        $size = apply_filters('plogins_waitlist_notify_batch_size', self::NOTIFY_BATCH_SIZE);

        return max(1, (int) $size);
    }

    private function shouldRenderForProduct(\WC_Product $product): bool
    {
        if (! ($this->getSettings()['show_on_single'] ?? true)) {
            return false;
        }

        return $this->acceptsSubscriptions($product);
    }

    /**
     * Published and not behind a password; a variation's parent too, since a
     * disabled variation is private and its parent carries the password.
     */
    private function isPublic(\WC_Product $product): bool
    {
        $parentId = $product->get_parent_id();
        $parent = $parentId > 0 ? wc_get_product($parentId) : null;

        if ($parentId > 0 && ! $parent instanceof \WC_Product) {
            return false;
        }

        foreach (array_filter([$product, $parent]) as $item) {
            if ('publish' !== $item->get_status() || post_password_required($item->get_id())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether this product can take signups at all, ignoring where the form was
     * placed. `show_on_single` only governs the automatic placement above, so it
     * must not reach the AJAX handler: merchants who turned it off to drop the
     * shortcode in themselves saw a form on the page while every shopper who
     * submitted it got "Waitlist is unavailable for this product".
     *
     * Filter `plogins_waitlist_accepts_subscriptions` lets another plugin take
     * a product out: Rezervo returns false for a pre-order, which already has
     * its own button, so the shopper is not offered "Notify me" next to it.
     */
    private function acceptsSubscriptions(\WC_Product $product): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        $accepts = $product->is_type('variable')
            || ! $product->is_in_stock()
            || $product->get_stock_status() === 'onbackorder';

        /**
         * Filter whether a product or variation takes waitlist signups.
         *
         * Decides the form on the product page, the per-variation flag and the
         * signup handler alike, so returning false removes the waitlist for it.
         *
         * @param bool        $accepts Whether signups are accepted.
         * @param \WC_Product $product The product or variation.
         */
        return (bool) apply_filters('plogins_waitlist_accepts_subscriptions', $accepts, $product);
    }

    private function isEnabled(): bool
    {
        return (bool) ($this->isEnabled)();
    }

    /**
     * @return array<string, mixed>
     */
    private function getSettings(): array
    {
        $settings = ($this->settings)();

        return is_array($settings) ? $settings : [];
    }

    private function defaultMessage(string $key): string
    {
        return $this->defaultMessages[$key] ?? '';
    }
}
