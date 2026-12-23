<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::get('/discounts', function () {
    return view('discounts');
});
Route::get('/contact-us', function () {
    return view('contact-us');
});
Route::get('/privacy-policy', function () {
    return view('privacy-policy');
});
Route::get('data-safety', function () {
    return view('data-safety');
});
// Public registration is disabled: employees are created only from the admin panel.
Auth::routes(['register' => false]);
Route::prefix('/admin')->namespace('Admin')->group(function(){
  //All the admin routes will be defined here...
	Route::match(['get','post'],'/email','AdminController@emaillogin');
	Route::match(['get', 'post'], '/', 'AdminController@login')->name('admin.login');
	Route::post('/send-otp', 'AdminController@sendOtp')->name('admin.send.otp');
	Route::get('logout','AdminController@logout');
	Route::group(['middleware' => ['user']], function () {
		Route::match(['get', 'post'], '/dashboard', 'AdminController@dashboard');
		Route::match(['get', 'post'], '/profile', 'AdminController@profile');
		Route::match(['get', 'post'], '/settings', 'AdminController@settings');
		Route::match(['get', 'post'], '/change-picture', 'AdminController@changeAdminLogo');
		Route::match(['get', 'post'], '/update-password', 'AdminController@changeAdminPassword');
		Route::match(['get', 'post'], '/checkAdminPassword', 'AdminController@checkAdminPassword');
		Route::match(['get', 'post'], '/status', 'AdminController@status');

		Route::match(['get', 'post'], '/dvrs', 'DataController@dvrs');

		Route::match(['get', 'post'], '/categories', 'DataController@categories');
		Route::match(['get', 'post'], '/add-edit-category/{id?}', 'DataController@addEditCategory');
		Route::match(['get', 'post'], '/save-category', 'DataController@saveCategory');

		Route::match(['get', 'post'], '/make', 'DataController@make');
		Route::match(['get', 'post'], '/add-edit-make/{id?}', 'DataController@addEditMake');
		Route::match(['get', 'post'], '/save-make', 'DataController@saveMake');

		/*Department Routes Starts*/
		Route::match(['get', 'post'], '/departments', 'DepartmentController@departments');
		Route::match(['get', 'post'], '/add-edit-department/{id?}', 'DepartmentController@addEditDepartment');
		Route::match(['get', 'post'], '/save-department', 'DepartmentController@saveDepartment');
		/*Department Routes Ends*/

		/*Designations Routes Starts*/
		Route::match(['get', 'post'], '/designations', 'DesignationController@designations');
		Route::match(['get', 'post'], '/add-edit-designation/{id?}', 'DesignationController@addEditDesignation');
		Route::match(['get', 'post'], '/save-designation', 'DesignationController@saveDesignation');
		Route::match(['get', 'post'], '/get-dept-designation', 'DesignationController@getDeptDesignations');
		/*Designations Routes Ends*/

		/*Users Routes Starts*/
		Route::match(['get', 'post'], '/users', 'UsersController@users');
		Route::match(['get', 'post'], '/add-edit-user/{id?}', 'UsersController@addEditUser');
		Route::match(['get', 'post'], '/save-user', 'UsersController@saveUser');

		Route::post('/delete-user-proof', 'UsersController@deleteUserProof');

		// Add alongside your other admin routes
		Route::post('/get-cities-by-subregions', 'UsersController@getCitiesBySubRegions');

		Route::get('users/{id}/products', 'UsersController@userProducts')
        ->name('admin.users.products');

    	Route::post('users/{id}/products', 'UsersController@saveUserProducts')->name('admin.users.products.save');

    	Route::get('users/{id}/attendance-settings',
		    'AttendanceSettingsController@index')
		    ->name('admin.users.attendance.settings');
		 
		Route::post('users/{id}/attendance-settings/save',
		    'AttendanceSettingsController@save')
    	->name('admin.users.attendance.settings.save');

    	Route::get('users/{id}/app-manual-pdf', 'UsersController@downloadAppManualPdf')->name('admin.users.app-manual-pdf');


		Route::match(['get', 'post'], 'user-reset-pin/{userid}', 'UsersController@resetPin');
		Route::match(['get', 'post'], '/open-user-dept-modal', 'UsersController@openUserDeptModal');
		Route::match(['get', 'post'], '/append-designation-info', 'UsersController@appendDesignationInfo');
		Route::match(['get', 'post'], '/get-sub-regions', 'UsersController@getSubRegions');
		Route::match(['get', 'post'], '/add-user-dept-designation', 'UsersController@addUserDeptDesignation');
		Route::match(['get', 'post'], '/append-customers', 'UsersController@appendCustomers');
		Route::match(['get', 'post'], '/update-role/{id}', 'UsersController@updateRole');
		/*Users Routes Ends*/

		Route::match(['get', 'post'], '/user-incentives', 'UsersController@userIncentives');
		Route::match(['get', 'post'], '/add-edit-user-incentive/{id?}', 'UsersController@addEditUserIncentive');
		Route::match(['get', 'post'], '/save-user-incentive', 'UsersController@saveUserIncentive');
		Route::match(['get', 'post'], '/delete-user-incentive/{id}', 'UsersController@deleteUserIncentive');

		Route::match(['get', 'post'], '/customer-register-requests', 'UsersController@customerRegisterRequests');
		Route::match(['get', 'post'], '/close-customer-register-request/{id}', 'UsersController@closeCustomerRegisterRequest');
		Route::match(['get', 'post'], '/customer-register-request/{id}', 'UsersController@showCustomerRegisterRequestDetails');
		Route::match(['get', 'post'], '/customer-register-request/{id}/verify', 'UsersController@verifyCustomerRequest');

		/*Country Routes Starts*/
		Route::match(['get', 'post'], '/countries', 'CountryController@countries');
		Route::match(['get', 'post'], '/add-edit-country/{id?}', 'CountryController@addEditCountry');
		Route::match(['get', 'post'], '/save-country', 'CountryController@saveCountry');
		/*Country Routes Ends*/

		/*State Routes Starts*/
		Route::match(['get', 'post'], '/states', 'StateController@states');
		Route::match(['get', 'post'], '/add-edit-state/{id?}', 'StateController@addEditState');
		Route::match(['get', 'post'], '/save-state', 'StateController@saveState');
		Route::match(['get', 'post'], '/get-states', 'StateController@getStates');
		/*State Routes Ends*/

		/*City Routes Starts*/
		Route::match(['get', 'post'], '/cities', 'CityController@cities');
		Route::match(['get', 'post'], '/add-edit-city/{id?}', 'CityController@addEditCity');
		Route::match(['get', 'post'], '/save-city', 'CityController@saveCity');
		Route::match(['get', 'post'], '/get-cities', 'CityController@getCities');
		/*City Routes Ends*/

		/*Region  Routes Starts*/
		Route::match(['get', 'post'], '/regions', 'RegionController@regions');
		Route::match(['get', 'post'], '/add-edit-region/{id?}', 'RegionController@addEditRegion');
		Route::match(['get', 'post'], '/save-region', 'RegionController@saveRegion');
		Route::match(['get', 'post'], '/get-state-cities', 'RegionController@getStateCities');
		/*Region Routes Ends*/


		Route::match(['get', 'post'], '/lost-sales-info', 'DataController@lostSalesInfo');
		Route::match(['get', 'post'], '/lost-sales-info-detail', 'DataController@lostSalesInfoDetail');

		Route::prefix('/channel-partners')->group(function () {

		    // Listing — GET /admin/channel-partners
		    Route::get('/', 'ChannelPartnerController@index')
		         ->name('admin.channel-partners.index');

		    // Add form — GET /admin/channel-partners/add
		    Route::get('/add', 'ChannelPartnerController@addEdit')
		         ->name('admin.channel-partners.create');

		    // Edit form — GET /admin/channel-partners/{id}/edit
		    Route::get('/{id}/edit', 'ChannelPartnerController@addEdit')
		         ->name('admin.channel-partners.edit');

		    // Save (add or update) — POST /admin/channel-partners/save  [AJAX]
		    Route::post('/save', 'ChannelPartnerController@save')
		         ->name('admin.channel-partners.save');

		    // Stage change — POST /admin/channel-partners/{id}/stage  [AJAX]
		    Route::post('/{id}/stage', 'ChannelPartnerController@updateStage')
		         ->name('admin.channel-partners.stage');

		    // Generate onboarding link — POST /admin/channel-partners/{id}/send-link  [AJAX]
		    Route::post('/{id}/send-link', 'ChannelPartnerController@sendOnboardingLink')
		         ->name('admin.channel-partners.send-link');

		});
		
		/*Dealer Routes Starts*/
		Route::match(['get', 'post'], '/dealers', 'DealerController@dealers');
		Route::match(['get', 'post'], '/add-edit-dealer/{id?}', 'DealerController@addEditDealer');
		Route::match(['get', 'post'], '/save-dealer', 'DealerController@saveDealer');
		Route::match(['get', 'post'], 'dealer-reset-pin/{dealerid}', 'DealerController@resetPin');
		Route::match(['get', 'post'], '/manage-dealer-stock/{id}', 'DealerController@manageDealerStock');
		Route::match(['get', 'post'], '/dealer-special-discount/{id}', 'DealerController@dealerSpecialDiscount');

		Route::get('dealers/{id}/products', 'DealerController@dealerProducts')->name('admin.dealers.products');;
		Route::post('dealers/{id}/products', 'DealerController@saveDealerProducts');

		//Dealer Market Product Infos
		Route::match(['get', 'post'], '/dealer/market-product-infos', 'DealerController@marketProductInfos');
		

		Route::match(['get', 'post'], '/qty-discounts', 'DealerController@qtyDiscounts');
		Route::match(['get', 'post'], '/add-edit-qty-discount/{id?}', 'DealerController@addEditQtyDiscount');
		Route::match(['get', 'post'], '/save-qty-discount', 'DealerController@saveProductDiscount');
		Route::match(['get', 'post'], '/delete-qty-discount/{id}', 'DealerController@deleteQtyDiscount');

		Route::match(['get', 'post'], '/dealer-users/{dealerid}', 'DealerController@dealerUsers');
		Route::match(['get', 'post'], '/add-edit-dealer-user/{id?}', 'DealerController@addEditDealerUser');
		Route::match(['get', 'post'], '/save-dealer-user', 'DealerController@saveDealerUser');
		Route::match(['get', 'post'], '/delete-dealer-user/{id}', 'DealerController@deleteDealerUser');

		/*Dealer  Routes Ends*/

		/*Dealer Routes Starts*/
		Route::match(['get', 'post'], '/dealer-incentives', 'DealerController@dealerIncentives');
		Route::match(['get', 'post'], '/add-edit-dealer-incentive/{id?}', 'DealerController@addEditDealerIncentive');
		Route::match(['get', 'post'], '/save-dealer-incentive', 'DealerController@saveDealerIncentive');
		Route::match(['get', 'post'], '/delete-dealer-incentive/{id}', 'DealerController@deleteDealerIncentive');

		Route::match(['get', 'post'], '/dealer-atod', 'DealerController@dealerAtod');
		Route::match(['get', 'post'], '/add-edit-atod/{id?}', 'DealerController@addEditAtod');
		Route::match(['get', 'post'], '/save-atod', 'DealerController@saveAtod');
		Route::match(['get', 'post'], '/delete-atod/{id}', 'DealerController@deleteAtod');
		/*Dealer  Routes Ends*/

		/*Raw Material Routes Starts*/
		Route::match(['get', 'post'], '/raw-materials', 'ProductsController@rawMaterials');
		Route::match(['get', 'post'], '/add-edit-raw-material/{id?}', 'ProductsController@addEditRawMaterial');
		Route::match(['get', 'post'], '/save-raw-material', 'ProductsController@saveRawMaterial');
		Route::match(['get', 'post'], '/delete-product-document/{type}/{proid}', 'ProductsController@deleteProductDocument');
		/*Raw Material  Routes Ends*/

		/*Packing Sizes Routes Starts*/
		Route::match(['get', 'post'], '/packing-sizes', 'ProductsController@packingSizes');
		Route::match(['get', 'post'], '/add-edit-packing-size/{id?}', 'ProductsController@addEditPckingSize');
		Route::match(['get', 'post'], '/save-packing-size', 'ProductsController@savePackingSize');
		Route::match(['get', 'post'], '/delete-packing-size/{id}', 'ProductsController@deletePackingSize');
		/*Packing Sizes  Routes Ends*/

		/*Labels Routes Starts*/
		Route::match(['get', 'post'], '/labels', 'LabelController@labels');
		Route::match(['get', 'post'], '/add-edit-label/{id?}', 'LabelController@addEditLabel');
		Route::match(['get', 'post'], '/save-label', 'LabelController@saveLabel');
		/*Labels Routes Ends*/


		Route::match(['get', 'post'], '/machines', 'MachineController@machines');
		Route::match(['get', 'post'], '/add-edit-machine/{id?}', 'MachineController@addEditMachine');
		Route::match(['get', 'post'], '/save-machine', 'MachineController@saveMachine');
		Route::match(['get', 'post'], '/delete-machine/{id}', 'MachineController@deleteMachine');

		/*Packing Types Routes Starts*/
		Route::match(['get', 'post'], '/packing-types', 'ProductsController@packingTypes');
		Route::match(['get', 'post'], '/add-edit-packing-type/{id?}', 'ProductsController@addEditPackingType');
		Route::match(['get', 'post'], '/save-packing-type', 'ProductsController@savePackingType');
		/*Packing Types  Routes Ends*/

		Route::match(['get', 'post'], '/product-class', 'ProductClassController@productClass');
		Route::match(['get', 'post'], '/add-edit-product-class/{id?}', 'ProductClassController@addEditProductClass');
		Route::match(['get', 'post'], '/save-product-class', 'ProductClassController@saveProductClass');
		Route::match(['get', 'post'], '/delete-product-class/{id}', 'ProductClassController@deleteProductClass');

		Route::match(['get', 'post'], '/checklists', 'ChecklistController@checklists');
		Route::match(['get', 'post'], '/add-edit-checklist/{id?}', 'ChecklistController@addEditChecklist');
		Route::match(['get', 'post'], '/save-checklist', 'ChecklistController@saveChecklist');
		/*Product Routes Starts*/
		Route::match(['get', 'post'], '/products', 'ProductsController@products');
		Route::match(['get', 'post'], '/add-edit-product/{id?}', 'ProductsController@addEditProduct');
		Route::match(['get', 'post'], '/save-product', 'ProductsController@saveProduct');
		Route::match(['get', 'post'], '/product-qc/{id}', 'ProductsController@productQc');
		Route::match(['get', 'post'], '/product-costing/{id}', 'ProductsController@productCosting');
		Route::match(['get', 'post'], '/get-product-inherit-layout', 'ProductsController@getProductInheritLayout');
		Route::match(['get', 'post'], '/add-more-raw-material', 'ProductsController@addMoreRawMaterial');
		Route::match(['get', 'post'], '/calculate-rm-cost', 'ProductsController@calculateRMCost');
		Route::post('/products/toggle-not-available', 'ProductsController@toggleNotAvailable');
		Route::post('/products/toggle-discontinued', 'ProductsController@toggleDiscontinued');
		/*Product Routes Ends*/


		Route::get(
		    'additional-cost',
		    'AdditionalCostController@index'
		)->name('admin.additional-cost.index');

		// Page 2 – preview (GET with product id)
		Route::get(
		    'additional-cost/preview/{product}',
		    'AdditionalCostController@preview'
		)->name('admin.additional-cost.preview');


		Route::match(['get', 'post'], '/product-discounts', 'ProductsController@productDiscounts');
		Route::match(['get', 'post'], '/add-edit-product-discount/{id?}', 'ProductsController@addEditProductDiscount');
		Route::match(['get', 'post'], '/save-product-discount', 'ProductsController@saveProductDiscount');
		Route::match(['get', 'post'], '/delete-product-discount/{disid}', 'ProductsController@deleteProductDiscount');


		/*Customer Routes Starts*/
		Route::match(['get', 'post'], '/customers', 'CustomerController@customers');
		Route::post('customer-status-toggle', 'CustomerController@toggleStatus');
		Route::match(['get', 'post'], '/add-edit-customer/{id?}', 'CustomerController@addEditCustomer');
		Route::match(['get', 'post'], '/save-customer', 'CustomerController@saveCustomer');
		Route::match(['get', 'post'], '/append-discount-details', 'CustomerController@appedDiscountDetails');
		Route::match(['get', 'post'], '/add-customer-discount', 'CustomerController@addCustomerDiscount');
		Route::match(['get', 'post'], '/append-marketing-users', 'CustomerController@appendMarketingUsers');
		Route::match(['get', 'post'], '/register-requests', 'CustomerController@registerRequests');
		Route::match(['get', 'post'], '/delete-register-request/{id}', 'CustomerController@deleteRegisterRequest');
		Route::match(['get', 'post'], '/customer/fetch-products-by-type', 'CustomerController@fetchProductsByType')->name('customer.fetch.products.by.type');

		/*Customer  Routes Ends*/

		Route::match(['get', 'post'], '/customer-discounts', 'CustomerController@customerDiscounts');
		Route::match(['get', 'post'], '/add-edit-customer-discount/{id?}', 'CustomerController@addEditCustomerDiscount');
		Route::match(['get', 'post'], '/save-customer-discount', 'CustomerController@saveCustomerDiscount');
		Route::match(['get', 'post'], '/delete-customer-discount/{disid}', 'CustomerController@deleteCustomerDiscount');

		//Purchase and Sale Order Detail
		Route::match(['get', 'post'], '/customer-purchase-order-detail/{id}', 'OrdersController@customerPurchaseOrderDetail');
		Route::match(['get', 'post'], '/dealer-purchase-order-detail/{id}', 'OrdersController@dealerPurchaseOrderDetail');
		Route::match(['get', 'post'], '/update-dealer-po-status', 'OrdersController@UpdateDealerPoStatus');
		Route::match(['get', 'post'], '/update-dealer-po-qty', 'OrdersController@UpdateDealerPoQty');
		Route::match(['get', 'post'], '/open-po-adjust-modal', 'OrdersController@openPoAdjustModal');
		Route::match(['get', 'post'], '/update-po-adjustment', 'OrdersController@updatePoAdjustment');
		Route::match(['get', 'post'], '/link-dealer-product', 'OrdersController@linkDealerProduct');
		Route::match(['get', 'post'], '/mark-urgent-po-item', 'OrdersController@markUrgentPoItem');
		Route::match(['get', 'post'], '/mark-po-item-on-hold-date', 'OrdersController@markPoItemOnHold');
		Route::match(['get', 'post'], '/fetch-product-qty-discounts', 'OrdersController@fetchProductQtyDiscounts');

		//Inventory Management
		Route::match(['get', 'post'], '/add-incoming-material', 'InventoryController@addIncomingMaterial');
		Route::match(['get', 'post'], '/append-material-details', 'InventoryController@appendMaterialDetails');
		// Soft duplicate check for Add Incoming Material: warns that a batch
		// number is already on the books, but never blocks the entry.
		Route::get('/inventory/check-batch-no', 'InventoryController@checkBatchNo');
		Route::match(['get', 'post'], '/inventory/rm', 'InventoryController@rawMaterials');
		Route::match(['get', 'post'], '/inventory/update-rm-status/{id}', 'InventoryController@updateRmStatus');
		Route::match(['get', 'post'], '/rm-inventory-media/{id}', 'InventoryController@rmInventoryMedia');
		Route::match(['get', 'post'], '/save-rm-inventory-media', 'InventoryController@saveRmInventoryMedia');
		Route::match(['get', 'post'], '/delete-rm-inventory-media/{mediaid}', 'InventoryController@deleteRmInventoryMedia');
		Route::match(['get', 'post'], '/inventory/material-tracking', 'InventoryController@rawMaterialTracking');
		Route::match(['get', 'post'], '/inventory/rm-pdf/{id}/{type}', 'InventoryController@downloadRMpdf');

		Route::match(['get', 'post'], '/incoming-entries/packing-material', 'InventoryController@packingMaterials');
		// Only while nothing has gone out of the type since it arrived —
		// App\Services\PackingReceiptService decides, under a lock.
		Route::post('/incoming-entries/packing-material/delete/{id}', 'InventoryController@deletePackingReceipt');
		Route::match(['get', 'post'], '/inventory/rm-samples/{id}', 'InventoryController@rmSamples');
		Route::match(['get', 'post'], '/inventory/rm-packing-labels/{id}', 'InventoryController@rmPackingLabel');

		Route::match(['get', 'post'], '/inventory/osp', 'InventoryController@ospProducts');
		Route::match(['get', 'post'], '/inventory/update-osp-status/{id}', 'InventoryController@updateOspStatus');
		Route::match(['get', 'post'], '/inventory/osp-tracking', 'InventoryController@ospTracking');
		Route::match(['get', 'post'], '/inventory/osp-pdf/{id}/{type}', 'InventoryController@downloadOSPpdf');

		Route::match(['get', 'post'], '/osp-media/{id}', 'InventoryController@ospMedia');
		Route::match(['get', 'post'], '/save-osp-media', 'InventoryController@saveOspMedia');
		Route::match(['get', 'post'], '/delete-osp-media/{mediaid}', 'InventoryController@deleteOspMedia');

		Route::match(['get', 'post'], '/inventory/osp-samples/{id}', 'InventoryController@ospSamples');
		Route::match(['get', 'post'], '/inventory/osp-packing-labels/{id}', 'InventoryController@ospPackingLabel');
		Route::match(['get', 'post'], '/inventory/get-product-labels', 'InventoryController@getProductLabels');


		//Notification Route
		Route::match(['get', 'post'], '/save-notification-token', 'NotificationController@saveNotificationToken');

		//Orders Route
		Route::match(['get', 'post'], '/customer-orders', 'OrdersController@customerOrders');
		Route::match(['get', 'post'], '/dealer-orders', 'OrdersController@dealerOrders');
		// The Sale Invoice details popup on a completed order's product line.
		Route::get('/dealer-orders/invoices/{orderItemId}', 'OrdersController@dealerOrderInvoices');
		Route::match(['get', 'post'], '/po-dispatch-planning', 'OrdersController@POdispatchPlanning');
		Route::match(['get', 'post'], '/get-product-batches', 'OrdersController@getProductBatches');
		Route::match(['get', 'post'], '/update-product-dispatch-qty', 'OrdersController@UpdateProductDispatchQty');
		Route::match(['get', 'post'], '/update-pro-dispatch-qty', 'OrdersController@UpdateProDispatchQty');
		// Batches PO Dispatch Planning may block material from, for one order line.
		Route::get('/po-dispatch-batches', 'OrdersController@poDispatchBatches');

		Route::match(['get', 'post'], '/finalize-do', 'OrdersController@finalizeDo');
		// {itemid} names the exact D.O. line: one issue can draw on several
		// batches, so an invoice may carry two lines of the same PO item.
		Route::match(['get', 'post'], '/undo-finalize-do/{saleinvoiceid}/{poitemid}/{itemid?}', 'OrdersController@undoFinalizeDo');
		Route::match(['get', 'post'], '/generate-do-numbers', 'OrdersController@generateDoNumbers');
		Route::match(['get', 'post'], '/do-ready', 'OrdersController@DoReady');
		// Put a D.O. line back on PO Dispatch Planning and return its stock.
		Route::post('/undo-do-ready', 'OrdersController@undoDoReady');
		Route::match(['get', 'post'], '/update-sale-invoice', 'OrdersController@updateSaleInvoice');
		Route::match(['get', 'post'], '/update-bulk-sale-invoice', 'OrdersController@updateBulkSaleInvoice');
		Route::match(['get', 'post'], '/bill-ready', 'OrdersController@BillReady');
		Route::match(['get', 'post'], '/dispatched-material', 'OrdersController@dispatchedMaterial');
		Route::match(['get', 'post'], '/update-transport-details', 'OrdersController@updateTransportDetails');
		Route::match(['get', 'post'], '/update-bulk-transport-details', 'OrdersController@updateBulkTransportDetails');

		Route::match(['get', 'post'], '/direct-customer-orders', 'DirectCustomerController@directCustomerOrders');
		Route::match(['get', 'post'], '/direct-customer-purchase-order-detail/{id}', 'DirectCustomerController@directCustomerPurchaseOrderDetail');
		Route::match(['get', 'post'], '/update-direct-customer-po-qty', 'DirectCustomerController@UpdateDirectCustomerPoQty');

		//Planning Sheet
		Route::match(['get', 'post'], '/pending-order', 'PlanController@pendingorder');

		Route::match(['get', 'post'], '/trader-orders', 'OrdersController@traderOrders');
		Route::match(['get', 'post'], '/trader-purchase-order-detail/{id}', 'OrdersController@traderPurchaseOrderDetail');
		Route::match(['get', 'post'], '/update-trader-po-qty', 'OrdersController@UpdateTraderPoPoQty');
		Route::match(['get', 'post'], '/open-trader-sale-invoice-modal', 'OrdersController@openTraderSaleInvoice');
		Route::match(['get', 'post'], '/create-trader-sale-invoice', 'OrdersController@createTraderSaleInvoice');

		Route::match(['get', 'post'], '/create-production-job-card', 'JobCardController@createProductionJobCard');
		Route::match(['get', 'post'], '/append-standard-recipe', 'JobCardController@appendStandardRecipe');
		Route::match(['get', 'post'], '/append-requirement-list', 'JobCardController@appendRequirementList');
		Route::match(['get', 'post'], '/add-rm-requirement', 'JobCardController@addRmRequirement');

		/*Batch Sheet Routes*/
		Route::match(['get', 'post'], '/create-batch-sheet', 'BatchSheetController@createBatchSheet');
		Route::match(['get', 'post'], '/append-batch-rm-requirements', 'BatchSheetController@batchRmRequirements');
		Route::match(['get', 'post'], '/batch-sheets', 'BatchSheetController@batchSheets');
		Route::match(['get', 'post'], '/batchsheet/batch-tracking', 'BatchSheetController@batchSheetTracking');
		Route::match(['get', 'post'], '/update-batch-sheet/{id}', 'BatchSheetController@updateBatchSheet');

		Route::match(['get', 'post'], '/batch-sheet-media/{id}', 'BatchSheetController@batchSheetMedia');
		Route::match(['get', 'post'], '/save-batch-sheet-media', 'BatchSheetController@saveBatchSheetMedia');
		Route::match(['get', 'post'], '/delete-batch-sheet-media/{mediaid}', 'BatchSheetController@deleteBatchSheetMedia');


		Route::match(['get', 'post'], '/batch-packing-labels/{id}', 'BatchSheetController@bactchpackingLabels');

		//Incoming Entry Controller
		/*
		 | Raw material entries. Named like its neighbours — finished
		 | products and packing material already read
		 | /incoming-entries/<what>, and "entry/rm" was the odd one out.
		 | /admin/entry/rm still redirects here, below, for anything
		 | already bookmarked.
		 */
		Route::match(['get', 'post'], '/incoming-entries/raw-material', 'IncomingentryController@rawMaterialsEntry');
		Route::match(['get', 'post'], 'delete-rm-entry/{id}', 'IncomingentryController@deleteRmEntry');
		Route::match(['get', 'post'], '/entry/srm', 'IncomingentryController@srmProductsEntry');
		Route::match(['get', 'post'], '/incoming-entries/finished-products', 'IncomingentryController@rfdmProductsEntry');

		/*
		 | Stock Adjustment — stores writing a batch down. The view route is
		 | the one database/migrations/..._add_stock_adjustment_module.php
		 | registers in `modules`, so the sidebar and the role screen both
		 | find it.
		 */
		Route::get('/stock-adjustment/finished-products', 'StockAdjustmentController@index');
		Route::post('/stock-adjustment/finished-products', 'StockAdjustmentController@store');
		Route::get('/stock-adjustment/history', 'StockAdjustmentController@history');
		// The same ledger the History popup draws, on paper.
		Route::get('/stock-adjustment/history-pdf', 'StockAdjustmentController@historyPdf');
		Route::post('/stock-adjustment/undo', 'StockAdjustmentController@undo');
		// The packing-material tab of the same screen.
		// The packing tab's own route, so the sidebar can highlight it and the
		// role screen can grant it on its own. Registered in `modules` by
		// database/migrations/..._add_packing_stock_adjustment_module.php.
		Route::get('/stock-adjustment/packing-material', 'StockAdjustmentController@packing');
		Route::post('/stock-adjustment/packing', 'StockAdjustmentController@storePacking');
		Route::get('/stock-adjustment/packing-history', 'StockAdjustmentController@packingHistory');
		Route::get('/stock-adjustment/packing-history-pdf', 'StockAdjustmentController@packingHistoryPdf');
		Route::post('/stock-adjustment/packing-undo', 'StockAdjustmentController@undoPacking');
		/*
		 | The raw-material tab of the same screen. Raw material is held in
		 | batches, so this one lists batches like the finished-product tab
		 | rather than a pool like packing.
		 */
		Route::get('/stock-adjustment/raw-material', 'StockAdjustmentController@rawMaterial');
		Route::post('/stock-adjustment/raw-material', 'StockAdjustmentController@storeRawMaterial');
		Route::get('/stock-adjustment/raw-material-history', 'StockAdjustmentController@rawMaterialHistory');
		Route::get('/stock-adjustment/raw-material-history-pdf', 'StockAdjustmentController@rawMaterialHistoryPdf');
		Route::post('/stock-adjustment/raw-material-undo', 'StockAdjustmentController@undoRawMaterial');
		// Flip one Allowed For flag on an RFD batch, from the entry list.
		Route::post('/inventory/batch-usage', 'IncomingentryController@updateBatchUsage');
		// Attach or replace a batch's COA / internal QC report, from the list.
		Route::post('/inventory/batch-document', 'IncomingentryController@updateBatchDocument');
		Route::match(['get', 'post'], '/entry/ihp', 'IncomingentryController@ihpProductsEntry');
		Route::match(['get', 'post'], 'delete-osp-entry/{id}', 'IncomingentryController@deleteOspEntry');
		Route::match(['get', 'post'], 'entry/labels', 'IncomingentryController@labelsEntry');

		Route::match(['get', 'post'], '/qcfs', 'AdminController@qcfs');
		Route::match(['get', 'post'], '/qcfs-reply/{id}', 'AdminController@qcfsReply');


		Route::match(['get', 'post'], '/notifications', 'NotificationController@notifications');
		Route::match(['get', 'post'], '/add-edit-notification/{id?}', 'NotificationController@addEditNotification');
		Route::match(['get', 'post'], '/save-notification', 'NotificationController@saveNotification');
		Route::match(['get', 'post'], '/send-push-notification', 'NotificationController@sendPushnotification');
		Route::match(['get', 'post'], '/process-notifications', 'NotificationController@processNotification');


		Route::match(['get', 'post'], '/quick-enquiries', 'EnquiryController@quickEnquiries');
		Route::match(['get', 'post'], '/dealership-enquiries', 'EnquiryController@dealershipEnquiries');
		Route::match(['get', 'post'], '/job-enquiries', 'EnquiryController@jobEnquiries');

		//Sampling routes
		Route::match(['get', 'post'], '/free-sampling', 'SamplingController@freeSampling');
		Route::get('sampling/{id}/download-pdf', 'SamplingController@downloadPdf')->name('sampling.download.pdf');
		Route::match(['get', 'post'], '/paid-sampling', 'SamplingController@paidSampling');
		//deperaceate
		Route::match(['get', 'post'], '/free-sampling-detail/{id}', 'SamplingController@freeSamplingDetail');

		Route::get('view-sampling/{id}', 'SamplingController@viewSampling');

		Route::post('sampling/add-item','SamplingController@addSamplingItem')->name('admin.sampling.addItem');

		Route::post('sampling/delete-item','SamplingController@deleteSamplingItem')->name('admin.sampling.deleteItem');

		Route::match(['get', 'post'], '/paid-sampling-detail/{id}', 'SamplingController@paidSamplingDetail');
		Route::match(['get', 'post'], '/mark-urgent-sample-item', 'SamplingController@markUrgentSampleItem');
		Route::match(['get', 'post'], '/update-sampling-status', 'SamplingController@updateSamplingStatus');
		Route::match(['get', 'post'], '/update-sampling-qty', 'SamplingController@updateSamplingQty');

		Route::match(['get', 'post'], '/sampling-dispatch-planning', 'SamplingController@samplingDispatchPlanning');
		Route::match(['get', 'post'], '/update-pro-sample-dispatch-qty', 'SamplingController@updateProSampleDispatchQty');
		Route::match(['get', 'post'], '/sample-finalize-do', 'SamplingController@sampleFinalizeDo');
		Route::match(['get', 'post'], '/undo-sampling-finalize-do/{saleinvoiceid}/{poitemid}', 'SamplingController@undoSampleFinalizeDO');
		Route::match(['get', 'post'], '/sampling-generate-do-numbers', 'SamplingController@samplingGenerateDoNumbers');
		Route::match(['get', 'post'], '/sample-do-ready', 'SamplingController@sampleDoReady');
		Route::match(['get', 'post'], '/update-bulk-sample-sale-invoice', 'SamplingController@updateBulkSampleSaleInvoice');
		Route::match(['get', 'post'], '/update-bulk-sample-lr-sale-invoice', 'SamplingController@updateBulkSampleLrSaleInvoice');
		Route::match(['get', 'post'], '/sample-bill-ready', 'SamplingController@sampleBillReady');
		Route::match(['get', 'post'], '/sample-dispatched-material', 'SamplingController@sampleDispatchedMaterial');

		/*
		 | Revamped two-step sampling flow.
		 |
		 | Step 1 — sampling-requests: one screen for all four statuses, picked
		 |          with ?status=pending|approved|closed|declined.
		 | Step 2 — sample-dispatch: replaces dispatch planning, finalize D.O.,
		 |          D.O. ready and bill ready.
		 */
		Route::prefix('/sampling-requests')->name('admin.sampling-requests.')->group(function () {
		    /*
		     | One screen, five clean URLs. They are declared separately rather
		     | than as /{status} so each has its own route uri, which is what the
		     | `user` middleware matches module permissions against.
		     */
		    Route::get('/', 'SamplingRequestController@index')->name('index');
		    Route::get('/pending', 'SamplingRequestController@pending')->name('pending');
		    Route::get('/approved', 'SamplingRequestController@approved')->name('approved');
		    Route::get('/closed', 'SamplingRequestController@closed')->name('closed');
		    Route::get('/declined', 'SamplingRequestController@declined')->name('declined');
		    Route::get('/{id}', 'SamplingRequestController@show')->name('show')->where('id', '[0-9]+');
		    Route::post('/{id}', 'SamplingRequestController@update')->name('update')->where('id', '[0-9]+');
		    Route::post('/{id}/approve', 'SamplingRequestController@approve')->name('approve')->where('id', '[0-9]+');
		    Route::post('/{id}/decline', 'SamplingRequestController@decline')->name('decline')->where('id', '[0-9]+');
		    Route::post('/{id}/mark-ready', 'SamplingRequestController@markReady')->name('mark-ready')->where('id', '[0-9]+');

		    // Query thread between the employee and the admin.
		    Route::get('/{id}/queries', 'SamplingRequestController@queries')->name('queries')->where('id', '[0-9]+');
		    Route::post('/{id}/raise-query', 'SamplingRequestController@raiseQuery')->name('raise-query')->where('id', '[0-9]+');
		});

		// Shared dealer / customer / employee picker for both steps.
		Route::get('/sampling-parties', 'SamplingRequestController@parties')->name('admin.sampling-parties');

		Route::prefix('/sample-dispatch')->name('admin.sample-dispatch.')->group(function () {
		    Route::get('/', 'SampleDispatchController@index')->name('index');
		    Route::get('/create', 'SampleDispatchController@create')->name('create');
		    Route::post('/', 'SampleDispatchController@store')->name('store');
		    Route::get('/requests', 'SampleDispatchController@readyRequests')->name('requests');
		    Route::get('/batches', 'SampleDispatchController@batches')->name('batches');
		});


		Route::match(['get', 'post'], '/offline-batches', 'OfflineBatchController@offlineBatches');
		Route::match(['get', 'post'], '/add-edit-offline-batch/{id?}', 'OfflineBatchController@addEditOfflineBatch');
		Route::match(['get', 'post'], '/save-offline-batch', 'OfflineBatchController@saveOfflineBatch');
		Route::match(['get', 'post'], '/delete-offline-batch/{id}', 'OfflineBatchController@deleteOfflineBatch');

		Route::match(['get', 'post'], '/voluntary-dispatch/create', 'VoluntaryDispatchController@create');
		Route::match(['get', 'post'], '/voluntary-dispatch/store', 'VoluntaryDispatchController@store');
		Route::match(['get', 'post'], '/voluntary-dispatches', 'VoluntaryDispatchController@list');
		Route::match(['get', 'post'], '/fetch-product-batch-consumptions', 'BatchSheetController@fetchProductBatchConsumptions');


		Route::get('/attendance-report', 'AttendanceReportController@index')->name('attendance.form');
		Route::post('/attendance-report/generate', 'AttendanceReportController@generate')->name('attendance.generate');

		/*
		 | Reports → Movement Analysis. The filters travel in the query string
		 | so a generated report can be bookmarked and handed straight to the
		 | PDF route. Registered in `modules` by
		 | database/migrations/..._add_reports_movement_analysis_module.php.
		 */
		/*
		 | Current Stock Position and Movement Analysis, each asked of
		 | finished product or of packing material.
		 |
		 | The path mirrors the menu — <section>/<material> — so a URL says
		 | where in the menu it came from, and the two halves of a section
		 | sit next to each other here as they do on screen.
		 */
		Route::get('/current-stock/finished-products', 'CurrentStockController@index');
		Route::get('/current-stock/finished-products/pdf', 'CurrentStockController@downloadPdf');
		Route::get('/current-stock/packing-material', 'PackingCurrentStockController@index');
		Route::get('/current-stock/packing-material/pdf', 'PackingCurrentStockController@downloadPdf');

		Route::get('/current-stock/raw-material', 'RawMaterialCurrentStockController@index');
		Route::get('/current-stock/raw-material/pdf', 'RawMaterialCurrentStockController@downloadPdf');

		Route::get('/movement-analysis/finished-products', 'MovementAnalysisController@index');
		Route::get('/movement-analysis/finished-products/pdf', 'MovementAnalysisController@downloadPdf');
		Route::get('/movement-analysis/packing-material', 'PackingMovementAnalysisController@index');
		Route::get('/movement-analysis/packing-material/pdf', 'PackingMovementAnalysisController@downloadPdf');
		Route::get('/movement-analysis/raw-material', 'RawMaterialMovementAnalysisController@index');
		Route::get('/movement-analysis/raw-material/pdf', 'RawMaterialMovementAnalysisController@downloadPdf');

		/*
		 | The addresses these pages used to answer on.
		 |
		 | Nothing is deployed, so no outside link points here — but plenty
		 | inside the app did, and a bookmark or a half-updated link landing
		 | on a 404 is a worse way to find that out than a redirect.
		 */
		Route::redirect('/entry/rfdm', '/admin/incoming-entries/finished-products');
		Route::redirect('/entry/rm', '/admin/incoming-entries/raw-material');
		Route::redirect('/inventory/pm', '/admin/incoming-entries/packing-material');
		Route::redirect('/product-current-stock', '/admin/current-stock/finished-products');
		Route::redirect('/product-current-stock/pdf', '/admin/current-stock/finished-products/pdf');
		Route::redirect('/movement-analysis', '/admin/movement-analysis/finished-products');
		Route::redirect('/movement-analysis/pdf', '/admin/movement-analysis/finished-products/pdf');
		Route::redirect('/stock-adjustment', '/admin/stock-adjustment/finished-products');
		Route::redirect('/packing-stock-adjustment', '/admin/stock-adjustment/packing-material');

		Route::get('/pending-orders-report', 'AdminPendingOrdersReportController@index')->name('admin.pending-orders-report.index');
		Route::post('/pending-orders-report/generate', 'AdminPendingOrdersReportController@generate')->name('admin.pending-orders-report.generate');
		Route::get('/pending-orders-report/download-pdf', 'AdminPendingOrdersReportController@downloadPdf')->name('admin.pending-orders-report.pdf');

		// Monthly Visit Analysis — admin-side generation of the PDF
		// that report:monthly-visit-analysis emails every month.
		Route::get('/monthly-visit-analysis', 'MonthlyVisitAnalysisController@index')->name('admin.monthly-visit-analysis.index');
		Route::get('/monthly-visit-analysis/download-pdf', 'MonthlyVisitAnalysisController@downloadPdf')->name('admin.monthly-visit-analysis.pdf');

		// Attendance screen view + filter
	    Route::get('attendance/view','AttendanceViewController@index');
	    Route::post('attendance/update-status','AttendanceViewController@updateStatus');

	    Route::get('/dvrs', 'UserDvrController@index');
		Route::get('dvrs/export-pdf',    'UserDvrController@exportPdf')->name('admin.dvrs.pdf');
		Route::get('/dvrs/{id}', 'UserDvrController@show');
		// Admin review: verify (one way only) and the query thread with the employee
		Route::post('dvrs/{id}/verify',      'UserDvrController@verify')->name('admin.dvrs.verify');
		Route::get('dvrs/{id}/queries',      'UserDvrController@queries')->name('admin.dvrs.queries');
		Route::post('dvrs/{id}/raise-query', 'UserDvrController@raiseQuery')->name('admin.dvrs.raise-query');


		// User Expenses
    Route::get('user-expenses',                         'UserExpenseController@index')->name('admin.user-expenses.index');
    Route::get('user-expenses/get-visits', 'UserExpenseController@getVisits');
	Route::post('user-expenses/{id}/update-status',     'UserExpenseController@updateStatus')->name('admin.user-expenses.update-status');
	Route::post('user-expenses/{id}/toggle-verified',   'UserExpenseController@toggleVerified')->name('admin.user-expenses.toggle-verified');
	Route::get('user-expenses/{id}/queries',            'UserExpenseController@getQueries')->name('admin.user-expenses.queries');
	Route::post('user-expenses/{id}/raise-query',       'UserExpenseController@raiseQuery')->name('admin.user-expenses.raise-query');
	Route::post('user-expenses/{id}/internal-remarks',       'UserExpenseController@saveInternalRemarks');

	Route::get('user-expenses/export-pdf', 'UserExpenseController@exportPdf');
	Route::get('user-expenses/export-category-summary', 'UserExpenseController@exportCategorySummaryPdf');
	Route::get('user-expenses/export-xls', 'UserExpenseController@exportXls');


	/*
|─────────────────────────────────────────────────────────────────────
| ROUTES — add/update in your admin routes file
|─────────────────────────────────────────────────────────────────────
*/
Route::get('attendance',                          'AdminAttendanceController@index')
     ->name('admin.attendance.index');
 
Route::get('attendance/quota-info',               'AdminAttendanceController@getQuotaInfo')
     ->name('admin.attendance.quota-info');


Route::get('attendance/export-pdf/{employeeId}',               'AdminAttendanceController@exportPdf')
     ->name('admin.attendance.export-pdf');
 
// ⚠️ create-record MUST come before {id}/update-status
Route::post('attendance/create-record',           'AdminAttendanceController@createRecord')
     ->name('admin.attendance.create-record');
 
Route::post('attendance/{id}/update-status',      'AdminAttendanceController@updateStatus')
     ->name('admin.attendance.update-status');



     Route::get('/email-templates',          'EmailTemplateController@index')->name('admin.email_templates.index');
Route::get('/email-templates/{id}/edit','EmailTemplateController@edit')->name('admin.email_templates.edit');
Route::post('/email-templates/{id}',    'EmailTemplateController@update')->name('admin.email_templates.update');

	
	Route::group(['prefix' => 'move-customers', 'as' => 'admin.move-customers.'], function () {
 
		    // Show the main form
		    Route::get('/','MoveCustomerController@index')
		         ->name('index');
		 
		    // AJAX: load customers for selected employee + subordinates
		    Route::get('load-customers',  'MoveCustomerController@loadCustomers')
		         ->name('load-customers');
		 
		    // POST: perform the move
		    Route::post('move','MoveCustomerController@moveCustomers')
		         ->name('move');
		        // GET: export PDF (respects bm_filter, city_filter, user_id params)
    		Route::get('export-pdf', 'MoveCustomerController@exportPdf')
         		->name('export-pdf');

		});
		// Add this BELOW your existing move-customers route group
		// in routes/web.php (inside your admin middleware group)

		Route::group(['prefix' => 'dealer-move-customers', 'as' => 'admin.dealer-move-customers.'], function () {

		    // Show the main form
		    Route::get('/', 'DealerMoveCustomerController@index')
		         ->name('index');

		    // AJAX: load customers for selected source (business_model / dealer)
		    Route::get('load-customers', 'DealerMoveCustomerController@loadCustomers')
		         ->name('load-customers');

		    // POST: perform the move (updates business_model + dealer_id on customers table)
		    Route::post('move', 'DealerMoveCustomerController@moveCustomers')
		         ->name('move');
		     Route::get('dealer-move-customers/export-pdf',       'DealerMoveCustomerController@exportPdf')->name('export-pdf');
		});

		// Add inside your admin middleware/prefix route group in routes/web.php

		Route::group(['prefix' => 'product-pricing', 'as' => 'admin.product-pricing.'], function () {

		    // Show product list with latest dealer prices
		    Route::get('/', 'ProductPricingController@index')
		         ->name('index');

		    // AJAX POST: update a single product row
		    Route::post('update/{id}', 'ProductPricingController@update')
		         ->name('update');

		    // Discont. and N.A. are saved on their own from the notify popup,
		    // which can then email the linked employees and dealers about the
		    // change (also used for dealer price changes).
		    Route::get('notify/{id}/recipients', 'ProductPricingController@notifyRecipients')
		         ->name('notify.recipients')->where('id', '[0-9]+');
		    Route::post('notify/{id}', 'ProductPricingController@notify')
		         ->name('notify')->where('id', '[0-9]+');
		    Route::post('discontinue/{id}', 'ProductPricingController@discontinue')
		         ->name('discontinue')->where('id', '[0-9]+');
		    Route::post('not-available/{id}', 'ProductPricingController@notAvailable')
		         ->name('not-available')->where('id', '[0-9]+');
		    Route::get('product-pricing/export-pdf', 'ProductPricingController@exportPdf')
     		->name('export-pdf');

		});

		Route::group(['prefix' => 'product-documents', 'as' => 'admin.product-documents.'], function () {
 
		    // Show all products with document status
		    Route::get('/', 'ProductDocumentController@index')
		         ->name('index');
		 
		    // AJAX POST: upload TL / MSDS for a single product
		    Route::post('upload/{id}', 'ProductDocumentController@upload')
		         ->name('upload');
		 
		    // AJAX POST: delete a specific document (TL or MSDS)
		    Route::post('delete/{id}/{field}', 'ProductDocumentController@deleteDocument')
		         ->name('delete');
		});


		// ── Price Requests (Admin) ─────────────────────────────────────────
		Route::get('/price-requests',                'CustomerPriceRequestController@index');
		Route::get('/price-requests/{id}',           'CustomerPriceRequestController@show');
		Route::post('/price-requests/{id}/approve',  'CustomerPriceRequestController@approve');
		Route::post('/price-requests/{id}/reject',   'CustomerPriceRequestController@reject');
		
	});
});
Route::match(['get', 'post'], '/send-notifications', 'Admin\NotificationController@sendNotifications');
Route::get('/home', 'HomeController@index')->name('home');
Route::get('/enquiry', 'IndexController@enquiry');
Route::post('/save-quick-enquiry', 'IndexController@saveQuickEnquiry');
Route::post('/save-dealership-enquiry', 'IndexController@saveDealershipEnquiry');
Route::post('/save-job-enquiry', 'IndexController@saveJobEnquiry');
// routes/web.php OR routes/api.php
Route::prefix('/export')->namespace('Export')->group(function(){
	Route::get('dvrs/csv', 'DvrExportController@exportCsv');
	Route::get('dvrs/user/csv', 'DvrExportController@exportUserDvrsCsv');
});
// Onboarding form shown to dealer — GET/POST /onboarding/{token}
Route::get('/onboarding/{token}',  'Admin\ChannelPartnerController@onboardingForm')
     ->name('onboarding.form');

Route::post('/onboarding/{token}', 'Admin\ChannelPartnerController@onboardingSubmit')
     ->name('onboarding.submit');