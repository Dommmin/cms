<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\PaymentProviderEnum;
use App\Enums\ShippingCarrierEnum;
use App\Events\OrderPaid;
use App\Events\OrderShipped;
use App\Infrastructure\Payments\BankTransferGateway;
use App\Infrastructure\Payments\CashOnDeliveryGateway;
use App\Infrastructure\Payments\P24\P24Client;
use App\Infrastructure\Payments\P24\P24Gateway;
use App\Infrastructure\Payments\P24\P24SignatureService;
use App\Infrastructure\Payments\Paynow\PaynowClient;
use App\Infrastructure\Payments\Paynow\PaynowGateway;
use App\Infrastructure\Payments\Paynow\PaynowSignatureService;
use App\Infrastructure\Payments\PayU\PayUClient;
use App\Infrastructure\Payments\PayU\PayUGateway;
use App\Infrastructure\Payments\PayU\PayUTokenService;
use App\Infrastructure\Payments\PayU\PayUWebhookVerifier;
use App\Infrastructure\Payments\Stripe\StripeCheckoutSessionService;
use App\Infrastructure\Payments\Stripe\StripeGateway;
use App\Infrastructure\Shipping\Furgonetka\FurgonetkaCarrier;
use App\Infrastructure\Shipping\Furgonetka\FurgonetkaClient;
use App\Infrastructure\Shipping\Furgonetka\FurgonetkaTokenService;
use App\Infrastructure\Shipping\InPost\InPostClient;
use App\Infrastructure\Shipping\InPost\InPostLockerCarrier;
use App\Infrastructure\Shipping\PickupCarrier;
use App\Listeners\GenerateDigitalDownloadLinks;
use App\Listeners\SendShippingNotification;
use App\Listeners\SyncOrderToBaseLinkerListener;
use App\Listeners\TrackPurchaseInGA4;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Wishlist;
use App\Observers\CategoryObserver;
use App\Observers\CustomerObserver;
use App\Observers\ProductObserver;
use App\Observers\ProductVariantPriceObserver;
use App\Observers\ProductVariantStockObserver;
use App\Observers\WishlistObserver;
use App\Services\BaseLinkerService;
use App\Services\GA4MeasurementProtocolService;
use App\Services\PaymentGatewayManager;
use App\Services\ShippingCarrierManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class EcommerceServiceProvider extends ServiceProvider
{
    /**
     * Register payment and shipping bindings.
     */
    public function register(): void
    {
        $this->app->singleton(PayUTokenService::class);
        $this->app->singleton(PayUClient::class);
        $this->app->singleton(PayUWebhookVerifier::class);
        $this->app->singleton(PayUGateway::class);
        $this->app->singleton(P24SignatureService::class);
        $this->app->singleton(P24Client::class);
        $this->app->singleton(P24Gateway::class);
        $this->app->singleton(PaynowSignatureService::class);
        $this->app->singleton(PaynowClient::class);
        $this->app->singleton(PaynowGateway::class);
        $this->app->singleton(StripeCheckoutSessionService::class);
        $this->app->singleton(StripeGateway::class);

        $this->app->singleton(FurgonetkaTokenService::class);
        $this->app->singleton(FurgonetkaClient::class);
        $this->app->singleton(InPostClient::class);
        $this->app->singleton(InPostLockerCarrier::class);

        $this->app->singleton(fn ($app): ShippingCarrierManager => new ShippingCarrierManager([
            ShippingCarrierEnum::DPD->value => new FurgonetkaCarrier($app->make(FurgonetkaClient::class), 'dpd_classic'),
            ShippingCarrierEnum::DPD_PICKUP->value => new FurgonetkaCarrier($app->make(FurgonetkaClient::class), 'dpd_pickup'),
            ShippingCarrierEnum::DHL->value => new FurgonetkaCarrier($app->make(FurgonetkaClient::class), 'dhl_parcel'),
            ShippingCarrierEnum::DHL_SERVICEPOINT->value => new FurgonetkaCarrier($app->make(FurgonetkaClient::class), 'dhl_servicepoint'),
            ShippingCarrierEnum::GLS->value => new FurgonetkaCarrier($app->make(FurgonetkaClient::class), 'gls_business'),
            ShippingCarrierEnum::INPOST->value => new FurgonetkaCarrier($app->make(FurgonetkaClient::class), 'inpost_kurier'),
            ShippingCarrierEnum::INPOST_LOCKER->value => $app->make(InPostLockerCarrier::class),
            ShippingCarrierEnum::PICKUP->value => new PickupCarrier(),
        ]));

        $this->app->singleton(fn ($app): PaymentGatewayManager => new PaymentGatewayManager([
            PaymentProviderEnum::P24->value => $app->make(P24Gateway::class),
            PaymentProviderEnum::PAYU->value => $app->make(PayUGateway::class),
            PaymentProviderEnum::PAYNOW->value => $app->make(PaynowGateway::class),
            PaymentProviderEnum::STRIPE->value => $app->make(StripeGateway::class),
            PaymentProviderEnum::CASH_ON_DELIVERY->value => new CashOnDeliveryGateway(),
            PaymentProviderEnum::BANK_TRANSFER->value => new BankTransferGateway(),
        ]));

        $this->app->singleton(GA4MeasurementProtocolService::class, fn (): GA4MeasurementProtocolService => new GA4MeasurementProtocolService(
            measurementId: (string) config('services.ga4.measurement_id', ''),
            apiSecret: (string) config('services.ga4.api_secret', ''),
        ));

        $this->app->singleton(BaseLinkerService::class, fn (): BaseLinkerService => new BaseLinkerService(
            apiToken: (string) config('services.baselinker.api_token', ''),
        ));
    }

    /**
     * Bootstrap e-commerce observers, event listeners, and routes.
     */
    public function boot(): void
    {
        $this->registerObservers();
        $this->registerEventListeners();
        $this->loadRoutes();
    }

    protected function registerObservers(): void
    {
        Product::observe(ProductObserver::class);
        ProductVariant::observe(ProductVariantPriceObserver::class);
        ProductVariant::observe(ProductVariantStockObserver::class);
        Category::observe(CategoryObserver::class);
        Wishlist::observe(WishlistObserver::class);
        Customer::observe(CustomerObserver::class);
    }

    protected function registerEventListeners(): void
    {
        Event::listen(OrderShipped::class, SendShippingNotification::class);
        Event::listen(OrderPaid::class, TrackPurchaseInGA4::class);
        Event::listen(OrderPaid::class, SyncOrderToBaseLinkerListener::class);
        Event::listen(OrderPaid::class, GenerateDigitalDownloadLinks::class);
    }

    protected function loadRoutes(): void
    {
        Route::middleware('api')
            ->prefix('api')
            ->group(base_path('routes/api/ecommerce.php'));
    }
}
