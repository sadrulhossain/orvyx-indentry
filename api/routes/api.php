<?php

use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\ApprovalRuleController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\BuyerAssignmentController;
use App\Http\Controllers\Api\V1\BuyerController;
use App\Http\Controllers\Api\V1\BuyerFactoryController;
use App\Http\Controllers\Api\V1\CalendarController;
use App\Http\Controllers\Api\V1\CommissionController;
use App\Http\Controllers\Api\V1\CommissionInvoiceController;
use App\Http\Controllers\Api\V1\CommissionRuleController;
use App\Http\Controllers\Api\V1\ContactPersonController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InspectionController;
use App\Http\Controllers\Api\V1\ItemController;
use App\Http\Controllers\Api\V1\ItemTemplateAttributeController;
use App\Http\Controllers\Api\V1\ItemTemplateController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\LeadItemController;
use App\Http\Controllers\Api\V1\LedgerController;
use App\Http\Controllers\Api\V1\LetterOfCreditController;
use App\Http\Controllers\Api\V1\LocalesController;
use App\Http\Controllers\Api\V1\LogoutController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\MasterDataCsvController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeImageController;
use App\Http\Controllers\Api\V1\MeMenusController;
use App\Http\Controllers\Api\V1\MeNotificationController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\MeSessionController;
use App\Http\Controllers\Api\V1\MoneyReceiptController;
use App\Http\Controllers\Api\V1\NotificationTemplateController;
use App\Http\Controllers\Api\V1\NumberSeriesController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PartyExpiryController;
use App\Http\Controllers\Api\V1\PaymentVoucherController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\PriceListController;
use App\Http\Controllers\Api\V1\PriceListLineController;
use App\Http\Controllers\Api\V1\PrincipalController;
use App\Http\Controllers\Api\V1\PrincipalImageController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProformaInvoiceController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\QuotationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SalesPersonController;
use App\Http\Controllers\Api\V1\SerialRecordController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SettingImageController;
use App\Http\Controllers\Api\V1\ShipmentBatchController;
use App\Http\Controllers\Api\V1\ShipmentController;
use App\Http\Controllers\Api\V1\SpareSupplyController;
use App\Http\Controllers\Api\V1\UnitConversionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserCsvController;
use App\Http\Controllers\Api\V1\UserImageController;
use App\Http\Controllers\Api\V1\UserSessionController;
use App\Http\Controllers\Api\V1\UserStatusController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Support\MasterData;
use Illuminate\Support\Facades\Route;

Route::bind('record', fn (string $value, Illuminate\Routing\Route $route) => MasterData::model((string) $route->parameter('list'))::query()->findOrFail($value));

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class);
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('meta/locales', LocalesController::class);
        Route::get('public/settings', [SettingController::class, 'publicShow']);
    });

    // Authenticated routes. Module routes add ->middleware('can:<permission>').
    Route::middleware(['auth:api', EnsureUserIsActive::class, 'throttle:api'])->group(function (): void {
        Route::get('me', MeController::class);
        Route::get('me/menus', MeMenusController::class);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::post('me/image', [MeImageController::class, 'store']);
        Route::delete('me/image', [MeImageController::class, 'destroy']);
        Route::get('me/sessions', [MeSessionController::class, 'index']);
        Route::delete('me/sessions/{session}', [MeSessionController::class, 'destroy']);
        Route::get('me/notifications', [MeNotificationController::class, 'index']);
        Route::post('me/notifications/read-all', [MeNotificationController::class, 'readAll']);
        Route::post('me/notifications/{notification}/read', [MeNotificationController::class, 'read']);
        Route::post('logout', LogoutController::class);
        Route::get('dashboard', DashboardController::class)->middleware('can:dashboard.view');

        Route::post('settings/logo', [SettingImageController::class, 'storeLogo']);
        Route::delete('settings/logo', [SettingImageController::class, 'destroyLogo']);
        Route::post('settings/favicon', [SettingImageController::class, 'storeFavicon']);
        Route::delete('settings/favicon', [SettingImageController::class, 'destroyFavicon']);
        Route::apiSingleton('settings', SettingController::class);

        // Access: users, roles (+ the permission list for the matrix), menu tree
        Route::patch('users/{user}/status', UserStatusController::class);
        Route::get('users/{user}/sessions', [UserSessionController::class, 'index']);
        Route::delete('users/{user}/sessions', [UserSessionController::class, 'destroy']);
        Route::get('users/roles', [UserController::class, 'roles']);
        Route::post('users/{user}/image', [UserImageController::class, 'store']);
        Route::delete('users/{user}/image', [UserImageController::class, 'destroy']);
        Route::get('users/export', [UserCsvController::class, 'export']);
        Route::post('users/import', [UserCsvController::class, 'import']);
        Route::apiResource('users', UserController::class);
        Route::apiResource('roles', RoleController::class);
        Route::get('permissions', PermissionController::class);
        Route::put('menus/reorder', [MenuController::class, 'reorder']);
        Route::get('menus', [MenuController::class, 'index']);
        Route::get('menus/{menu}', [MenuController::class, 'show']);
        Route::patch('menus/{menu}', [MenuController::class, 'update']);
        Route::post('menus', [MenuController::class, 'store']);
        Route::delete('menus/{menu}', [MenuController::class, 'destroy']);
        Route::apiResource('audit-logs', AuditLogController::class)->only(['index', 'show'])->parameters(['audit-logs' => 'auditLog'])->middleware('can:audit.view');

        // Platform services: files on records, notification wording
        Route::get('attachments/{type}/{id}', [AttachmentController::class, 'index'])->whereNumber('id');
        Route::post('attachments/{type}/{id}', [AttachmentController::class, 'store'])->whereNumber('id');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'show']);
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy']);
        Route::get('notification-templates', [NotificationTemplateController::class, 'index']);
        Route::get('notification-templates/{notificationTemplate}', [NotificationTemplateController::class, 'show']);
        Route::patch('notification-templates/{notificationTemplate}', [NotificationTemplateController::class, 'update']);

        Route::apiResource('number-series', NumberSeriesController::class)->only(['index', 'show', 'update'])->parameters(['number-series' => 'numberSeries']);
        Route::post('units/convert', UnitConversionController::class)->middleware('can:master_data.view');

        // Master data lists, one controller for all of them (config/master_data.php)
        Route::prefix('master/{list}')->where(['list' => implode('|', array_keys(config('master_data.lists'))), 'record' => '[0-9]+'])->group(function (): void {
            Route::get('export', [MasterDataCsvController::class, 'export']);
            Route::post('import', [MasterDataCsvController::class, 'import']);
            Route::get('/', [MasterDataController::class, 'index']);
            Route::post('/', [MasterDataController::class, 'store']);
            Route::get('{record}', [MasterDataController::class, 'show']);
            Route::patch('{record}', [MasterDataController::class, 'update']);
            Route::delete('{record}', [MasterDataController::class, 'destroy']);
        });

        // Parties: buyers, principals, sales persons (licence module "parties")
        Route::middleware('licence:parties')->group(function (): void {
            Route::get('buyers/export', [BuyerController::class, 'export']);
            Route::apiResource('buyers', BuyerController::class);
            Route::get('buyers/{buyer}/factories', [BuyerFactoryController::class, 'index']);
            Route::post('buyers/{buyer}/factories', [BuyerFactoryController::class, 'store']);
            Route::patch('factories/{factory}', [BuyerFactoryController::class, 'update']);
            Route::delete('factories/{factory}', [BuyerFactoryController::class, 'destroy']);
            Route::get('buyers/{buyer}/assignments', [BuyerAssignmentController::class, 'index']);
            Route::post('buyers/{buyer}/assignments', [BuyerAssignmentController::class, 'store']);
            Route::post('buyers/{buyer}/transfer', [BuyerAssignmentController::class, 'transfer']);

            Route::get('principals/export', [PrincipalController::class, 'export']);
            Route::apiResource('principals', PrincipalController::class);
            Route::get('principals/{principal}/{image}', [PrincipalImageController::class, 'show'])->whereIn('image', ['pi-header', 'pi-signature']);
            Route::post('principals/{principal}/{image}', [PrincipalImageController::class, 'store'])->whereIn('image', ['pi-header', 'pi-signature']);
            Route::delete('principals/{principal}/{image}', [PrincipalImageController::class, 'destroy'])->whereIn('image', ['pi-header', 'pi-signature']);
            Route::get('party-expiries', PartyExpiryController::class);

            Route::get('{party}/{id}/contacts', [ContactPersonController::class, 'index'])->whereIn('party', ['buyers', 'principals'])->whereNumber('id');
            Route::post('{party}/{id}/contacts', [ContactPersonController::class, 'store'])->whereIn('party', ['buyers', 'principals'])->whereNumber('id');
            Route::patch('contacts/{contact}', [ContactPersonController::class, 'update']);
            Route::delete('contacts/{contact}', [ContactPersonController::class, 'destroy']);

            Route::get('sales-persons/export', [SalesPersonController::class, 'export']);
            Route::get('sales-persons/{salesPerson}/buyers', [SalesPersonController::class, 'buyers']);
            Route::apiResource('sales-persons', SalesPersonController::class)->parameters(['sales-persons' => 'salesPerson']);
        });

        // Catalogue: item templates, items, price lists (licence module "items")
        Route::middleware('licence:items')->group(function (): void {
            Route::apiResource('item-templates', ItemTemplateController::class)->parameters(['item-templates' => 'itemTemplate']);
            Route::get('item-templates/{itemTemplate}/attributes', [ItemTemplateAttributeController::class, 'index']);
            Route::post('item-templates/{itemTemplate}/attributes', [ItemTemplateAttributeController::class, 'store']);
            Route::patch('template-attributes/{attribute}', [ItemTemplateAttributeController::class, 'update']);
            Route::delete('template-attributes/{attribute}', [ItemTemplateAttributeController::class, 'destroy']);

            Route::get('items/export', [ItemController::class, 'export']);
            Route::apiResource('items', ItemController::class);
            Route::put('items/{item}/specs', [ItemController::class, 'specs']);
            Route::get('items/{item}/prices', [ItemController::class, 'prices']);

            Route::apiResource('price-lists', PriceListController::class)->parameters(['price-lists' => 'priceList']);
            Route::post('price-lists/{priceList}/activate', [PriceListController::class, 'activate']);
            Route::post('price-lists/{priceList}/archive', [PriceListController::class, 'archive']);
            Route::post('price-lists/{priceList}/duplicate', [PriceListController::class, 'duplicate']);
            Route::get('price-lists/{priceList}/lines', [PriceListLineController::class, 'index']);
            Route::post('price-lists/{priceList}/lines', [PriceListLineController::class, 'store']);
            Route::get('price-lists/{priceList}/lines/export', [PriceListLineController::class, 'export']);
            Route::post('price-lists/{priceList}/lines/import', [PriceListLineController::class, 'import']);
            Route::patch('price-list-lines/{line}', [PriceListLineController::class, 'update']);
            Route::delete('price-list-lines/{line}', [PriceListLineController::class, 'destroy']);
        });

        // CRM: leads, activities, calendar (licence module "crm")
        Route::middleware('licence:crm')->group(function (): void {
            Route::get('leads/export', [LeadController::class, 'export']);
            Route::apiResource('leads', LeadController::class);
            Route::post('leads/{lead}/stage', [LeadController::class, 'stage']);
            Route::post('leads/{lead}/convert', [LeadController::class, 'convert']);
            Route::get('leads/{lead}/items', [LeadItemController::class, 'index']);
            Route::post('leads/{lead}/items', [LeadItemController::class, 'store']);
            Route::patch('lead-items/{leadItem}', [LeadItemController::class, 'update']);
            Route::delete('lead-items/{leadItem}', [LeadItemController::class, 'destroy']);

            Route::apiResource('activities', ActivityController::class);
            Route::post('activities/{activity}/done', [ActivityController::class, 'done']);

            Route::get('calendar', CalendarController::class)->middleware('can:calendar.view');
        });

        // Quotations (licence module "quotations")
        Route::middleware('licence:quotations')->group(function (): void {
            Route::get('quotations/export', [QuotationController::class, 'export']);
            Route::get('quotations/suggest', [QuotationController::class, 'suggest']);
            Route::apiResource('quotations', QuotationController::class);
            Route::get('quotations/{quotation}/document', [QuotationController::class, 'document']);
            Route::post('quotations/{quotation}/send', [QuotationController::class, 'send']);
            Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise']);
            Route::post('quotations/{quotation}/decision', [QuotationController::class, 'decide']);
            Route::post('quotations/{quotation}/cancel', [QuotationController::class, 'cancel']);
            Route::post('leads/{lead}/quotation', [QuotationController::class, 'fromLead']);
        });

        // After-shipment records (licence module "after_shipment")
        Route::middleware('licence:after_shipment')->group(function (): void {
            Route::apiResource('serial-records', SerialRecordController::class)->parameters(['serial-records' => 'serial_record']);
            Route::apiResource('shipment-batches', ShipmentBatchController::class)->parameters(['shipment-batches' => 'shipment_batch']);
            Route::apiResource('spare-supplies', SpareSupplyController::class)->parameters(['spare-supplies' => 'spare_supply']);
        });

        // Commission (licence module "commission")
        Route::middleware('licence:commission')->group(function (): void {
            Route::apiResource('commission-rules', CommissionRuleController::class)->parameters(['commission-rules' => 'commission_rule']);
            Route::get('commissions', [CommissionController::class, 'index']);
            Route::post('shipments/{shipment}/commissions/recalculate', [CommissionController::class, 'recalculate']);
            Route::apiResource('commission-invoices', CommissionInvoiceController::class)->parameters(['commission-invoices' => 'commission_invoice']);
            Route::post('commission-invoices/{commission_invoice}/issue', [CommissionInvoiceController::class, 'issue']);
            Route::post('commission-invoices/{commission_invoice}/cancel', [CommissionInvoiceController::class, 'cancel']);
            Route::get('commission-invoices/{commission_invoice}/document', [CommissionInvoiceController::class, 'document']);
            Route::post('commission-invoices/{commission_invoice}/receipts', [MoneyReceiptController::class, 'store']);
            Route::get('money-receipts', [MoneyReceiptController::class, 'index']);
            Route::post('money-receipts/{money_receipt}/void', [MoneyReceiptController::class, 'void']);
            Route::apiResource('payment-vouchers', PaymentVoucherController::class)->only(['index', 'store']);
            Route::post('payment-vouchers/{payment_voucher}/void', [PaymentVoucherController::class, 'void']);
        });

        // Reports (licence modules "reports" and "commission_statement")
        Route::middleware(['licence:reports', 'can:reports.view', 'throttle:reports'])->get('reports/sales', [ReportController::class, 'sales']);
        Route::middleware(['licence:commission_statement', 'can:commission_statement.view', 'throttle:reports'])->group(function (): void {
            Route::get('reports/commission', [ReportController::class, 'commission']);
            Route::get('reports/receivables', [ReportController::class, 'receivables']);
        });

        // Ledgers (licence module "ledgers")
        Route::middleware(['licence:ledgers', 'can:ledgers.view'])->group(function (): void {
            Route::get('ledgers/principals/{principal}', [LedgerController::class, 'principal']);
            Route::get('ledgers/sales-persons/{sales_person}', [LedgerController::class, 'salesPerson']);
        });

        // Approvals and inspections (licence module "approvals")
        Route::middleware('licence:approvals')->group(function (): void {
            Route::apiResource('approval-rules', ApprovalRuleController::class)->parameters(['approval-rules' => 'approval_rule']);
            Route::get('approvals', [ApprovalController::class, 'index']);
            Route::post('quotations/{quotation}/approval', [ApprovalController::class, 'request']);
            Route::post('approvals/{approval}/decision', [ApprovalController::class, 'decide']);
            Route::post('approvals/{approval}/withdraw', [ApprovalController::class, 'withdraw']);
            Route::apiResource('inspections', InspectionController::class);
            Route::post('inspections/{inspection}/complete', [InspectionController::class, 'complete']);
            Route::post('inspections/{inspection}/cancel', [InspectionController::class, 'cancel']);
        });

        // Orders, proforma invoices, purchase orders and letters of credit (licence module "orders")
        Route::middleware('licence:orders')->group(function (): void {
            Route::get('orders/export', [OrderController::class, 'export']);
            Route::apiResource('orders', OrderController::class);
            Route::post('orders/{order}/confirm', [OrderController::class, 'confirm']);
            Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
            Route::post('quotations/{quotation}/order', [OrderController::class, 'fromQuotation']);

            Route::post('orders/{order}/proforma-invoice', [ProformaInvoiceController::class, 'store']);
            Route::apiResource('proforma-invoices', ProformaInvoiceController::class)->only(['index', 'show', 'update', 'destroy'])->parameters(['proforma-invoices' => 'proforma_invoice']);
            Route::post('proforma-invoices/{proforma_invoice}/issue', [ProformaInvoiceController::class, 'issue']);
            Route::post('proforma-invoices/{proforma_invoice}/cancel', [ProformaInvoiceController::class, 'cancel']);
            Route::get('proforma-invoices/{proforma_invoice}/document', [ProformaInvoiceController::class, 'document']);

            Route::post('orders/{order}/purchase-order', [PurchaseOrderController::class, 'store']);
            Route::apiResource('purchase-orders', PurchaseOrderController::class)->only(['index', 'show', 'update', 'destroy'])->parameters(['purchase-orders' => 'purchase_order']);
            Route::post('purchase-orders/{purchase_order}/issue', [PurchaseOrderController::class, 'issue']);
            Route::post('purchase-orders/{purchase_order}/acknowledge', [PurchaseOrderController::class, 'acknowledge']);
            Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel']);
            Route::get('purchase-orders/{purchase_order}/document', [PurchaseOrderController::class, 'document']);

            Route::post('orders/{order}/letter-of-credit', [LetterOfCreditController::class, 'store']);
            Route::apiResource('letters-of-credit', LetterOfCreditController::class)->only(['index', 'show', 'update', 'destroy'])->parameters(['letters-of-credit' => 'letter_of_credit']);
            Route::post('letters-of-credit/{letter_of_credit}/status', [LetterOfCreditController::class, 'status']);
            Route::post('letters-of-credit/{letter_of_credit}/amendments', [LetterOfCreditController::class, 'amend']);
        });

        Route::middleware('licence:shipments')->group(function (): void {
            Route::post('orders/{order}/shipment', [ShipmentController::class, 'store']);
            Route::apiResource('shipments', ShipmentController::class)->only(['index', 'show', 'update', 'destroy']);
            Route::post('shipments/{shipment}/status', [ShipmentController::class, 'status']);
            Route::post('shipments/{shipment}/cancel', [ShipmentController::class, 'cancel']);
            Route::get('shipments/{shipment}/document', [ShipmentController::class, 'document']);
        });

        // <make:module routes> new modules register their routes above this line
    });
});
