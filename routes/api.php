<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::options('/{any}', function() {
    return response()->json('OK', 200);
})->where('any', '.*');


Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});  
Route::namespace('api')->middleware(['api.log'])->group(function () {
	Route::post('/check-version','ApiController@checkVersion');
	Route::get('/cities','ApiController@cities');
	Route::get('/windows-app-installer','ApiController@windowsAppInstaller');
	Route::post('/save-quick-enquiry', 'ApiController@saveQuickEnquiry');
	Route::post('/save-dealership-enquiry', 'ApiController@saveDealershipEnquiry');
	Route::post('/save-job-enquiry', 'ApiController@saveJobEnquiry');
	Route::post('/request-otp', 'ApiController@requestOtp');

	Route::get('/trial-reports-master','ApiController@trialReportsMaster');
	Route::get('/product-types','ApiController@productTypes');
	Route::get('/classes','ApiController@classes');
	Route::post('/delete-account','ApiController@deleteAccount');
	Route::match(['get', 'post'], '/categories','ApiController@categories');
	Route::match(['get', 'post'], '/products','ApiController@products');
	Route::match(['get', 'post'], '/monthly-turnover-discounts','ApiController@monthlyTurnoverDiscounts');
	Route::match(['get', 'post'], '/customer-mtod-spsod','ApiController@customerMtodSpsod');
	Route::match(['get', 'post'], '/generate-otp','ApiController@generateOtp');
	Route::match(['get', 'post'], '/register-request','ApiController@registerRequest');
	Route::match(['get', 'post'], '/notifications/{type}','ApiController@notifications');
	Route::match(['get', 'post'], '/other-master-list','ApiController@otherMasterList');
	Route::match(['get', 'post'], '/generate-product-pdf','ApiController@generateProductPdf');
	Route::prefix('dealer')->namespace('Dealers')->group(function(){
		Route::match(['get', 'post'], '/login','DealerController@login'); 
		Route::match(['get', 'post'], '/login-by-otp','DealerController@loginByOtp'); 
	});
	Route::middleware('DealerAuth')->group(function () {
		Route::prefix('dealer')->namespace('Dealers')->group(function(){
			Route::match(['get', 'post'], '/update-password','DealerController@updatePassword'); 
			Route::match(['get', 'post'], '/update-hash-salt','DealerController@updateHashSalt'); 
			Route::match(['get', 'post'], '/update-passcode-status','DealerController@updatePasscodeStatus'); 
			Route::match(['get', 'post'], '/profile','DealerController@profile'); 
			Route::match(['get', 'post'], '/add-on-users','DealerController@addOnUsers'); 
			Route::match(['get', 'post'], '/add-edit-add-on-user','DealerController@addEditAddOnUser'); 
			Route::match(['get', 'post'], '/delete-add-on-user','DealerController@deleteAddonUser'); 
			//Route::match(['get', 'post'], '/customers','DealerController@customers'); 
			Route::match(['get', 'post'], '/customers','DealerController@V2customers'); 
			Route::match(['get', 'post'], '/purchase-order','DealerController@purchaseOrder'); 
			Route::match(['get', 'post'], '/trader-purchase-order','DealerController@traderPurchaseOrder'); 
			Route::match(['get', 'post'], '/purchase-orders','DealerController@purchaseorderListing'); 
			Route::match(['get', 'post'], '/logout','DealerController@logout');
			Route::match(['get', 'post'], '/logout-all-devices','DealerController@logoutAllDevices');  
			Route::match(['get', 'post'], '/sale-invoice','DealerController@saleInvoice'); 
			Route::match(['get', 'post'], '/update-customer-payment-term','DealerController@updateCustomerPaymentTerm'); 
			Route::match(['get', 'post'], '/update-po','DealerController@updatePO'); 
			Route::match(['get', 'post'], '/po-adjustment','DealerController@purchaseOrderAdjustment');
			Route::match(['get', 'post'], '/delete-po','DealerController@deletePO');
			Route::match(['get', 'post'], '/in-transit-materials','DealerController@intransitMaterials');

			Route::match(['get', 'post'], '/v2-in-transit-materials','DealerController@v2intransitMaterials');

			Route::match(['get', 'post'], '/update-material-delivery','DealerController@updateMaterialDeliver');
			Route::match(['get', 'post'], '/fetch-products-stock','DealerController@fetchProductsStock');
			Route::match(['get', 'post'], '/update-products-stock','DealerController@updateProductsStock');
			Route::match(['get', 'post'], '/debit-credit-entry','DealerController@debitCreditEntry');
			Route::match(['get', 'post'], '/delete-debit-credit-entry/{id}','DealerController@deleteDebitCreditEntry');
			Route::match(['get', 'post'], '/get-debit-credit-account-of','DealerController@getDebitCreditAccountOf');
			Route::match(['get', 'post'], '/customer-purchase-return','DealerController@customerPurchaseReturn');
			Route::match(['get', 'post'], '/delete-customer-purchase-return','DealerController@deleteCustomerPurchaseReturn');
			Route::match(['get', 'post'], '/dealer-purchase-return','DealerController@dealerPurchaseReturn');
			Route::match(['get', 'post'], '/return-history','DealerController@return_history');
			Route::match(['get', 'post'], '/save-feedback','DealerController@saveFeedback');
			Route::match(['get', 'post'], '/market-products-info','DealerController@marketProductsInfo');
			Route::match(['get', 'post'], '/delete-market-products-info/{id}','DealerController@deleteMarketProductsInfo');
			Route::match(['get', 'post'], '/purchase-return-history','DealerController@dealerPurchaseReturnHistory');
			Route::match(['get', 'post'], '/stock-adjustment','DealerController@stockAdjustment');
			Route::match(['get', 'post'], '/stock-adjustment-logs','DealerController@stockAdjustmentLogs');
			Route::match(['get', 'post'], '/qcfs','DealerController@qcfs');
			Route::match(['get', 'post'], '/update-qcfs-visit-type','DealerController@updateQcfsVisitType');
			Route::match(['get', 'post'], '/linked-dealers','DealerController@linkedDealers');
			Route::match(['get', 'post'], '/transfer-stock','DealerController@transferStock');
			Route::match(['get', 'post'], '/transfer-stock-history','DealerController@transferStockHistory');
			Route::match(['get', 'post'], '/discounts','DealerController@discounts');

			Route::match(['get', 'post'], '/create-sample-request','DealerController@createSampleRequest');
			Route::match(['get', 'post'], '/samplings','DealerController@samplings');
			Route::match(['get', 'post'], '/update-sample-material-delivery','DealerController@updateSampleMaterialDelivery');

			Route::match(['get', 'post'], '/material-approval','DealerController@materialApproval');
			Route::match(['get', 'post'], '/material-approval-list','DealerController@materialApprovalList');

			Route::match(['get', 'post'], '/material-approval-feedback','DealerController@materialApprovalFeedback');
			Route::match(['get', 'post'], '/linked-products','DealerController@linkedProducts');

			Route::match(['get', 'post'], 'market-samples','DealerController@marketSamples');
			Route::match(['get', 'post'], 'create-market-sample','DealerController@createMarketSample');
			Route::match(['get', 'post'], 'edit-market-sample','DealerController@editMarketSample');

			Route::match(['get', 'post'], 'complaint-samples','DealerController@complaintSamples');
			Route::match(['get', 'post'], 'create-complaint-sample','DealerController@createComplaintSample');
			Route::match(['get', 'post'], 'edit-complaint-sample','DealerController@editComplaintSample');
			Route::match(['get', 'post'], 'sample-in-transit-materials','DealerController@sampleInTransitMaterials');

			Route::match(['get', 'post'], 'feedback-histories','DealerController@feedbackHistory');
			Route::match(['get', 'post'], 'delete-sale-invoice/{id}','DealerController@deleteSaleInvoice');
			Route::match(['get', 'post'], 'delete-bulk-sale-invoice','DealerController@deleteBulkSaleInvoice');
			Route::match(['get', 'post'], 'customer-invoice-sales','DealerController@customerInvoiceSales');

			Route::match(['get', 'post'], 'update-customer-latitude-longitude','DealerController@updateCustomerLatitudeLongitude');


			Route::match(['get', 'post'], 'save-purchase-projection','DealerController@savePurchaseProjection');
			Route::match(['get', 'post'], 'get-purchase-projection','DealerController@getPurchaseProjections');
			Route::match(['get', 'post'], 'get-monthly-projection-status','DealerController@getMonthlyProjectionStatus');
			Route::match(['get', 'post'], 'update-purchase-projection-action','DealerController@updatePurchaseProjectionAction');


			Route::match(['get', 'post'], 'get-monthly-sales-projection-status','DealerController@getMonthlySalesProjectionStatus');

			Route::match(['get', 'post'], 'get-sales-projection','DealerController@getSalesProjections');
			Route::match(['get', 'post'], 'purchase-data','DealerController@purchase_data');


			Route::match(['get', 'post'], '/sample-submission','DealerController@sampleSubmission');
			Route::match(['get', 'post'], '/update-sample-submission-values','DealerController@updateSampleSubmissionValues');
			Route::match(['get', 'post'], '/sample-submission-list','DealerController@sampleSubmissionList');
			Route::match(['get', 'post'], '/add-sample-submission-feedback','DealerController@addSampleSubsmissionFeedback');
			Route::match(['get', 'post'], '/close-sample-submission','DealerController@closeSampleSubmission');
			Route::match(['get', 'post'], '/return-sample-submission','DealerController@returnSampleSubmission');

			Route::match(['get', 'post'], '/masters','DealerController@masters');
			Route::match(['get', 'post'], '/calculate-product-packing-cost','DealerController@calculateProductPackingCost');
			Route::match(['get', 'post'], '/my-products-pdf','DealerController@myProductsPdf');

			// Monthly sale (dealer only)
			Route::match(['get', 'post'], '/monthly-sales','MonthlySaleController@index');
			Route::post('/add-monthly-sale','MonthlySaleController@store');
			Route::post('/edit-monthly-sale','MonthlySaleController@update');
			Route::post('/delete-monthly-sale','MonthlySaleController@destroy');

			// NEW: Linking Controller Routes
	        Route::get('/sub-dealers-list', 'LinkingController@linkedDealersList');
	        Route::post('/get-dealer-products', 'LinkingController@dealerLinkedProducts');
	        Route::post('/update-dealer-products', 'LinkingController@saveDealerProducts');

	        //report
	        Route::post('report', 'DealerReportController@generate');

		});
	});

	Route::prefix('customer')->namespace('Customers')->group(function(){
		Route::match(['get', 'post'], '/login','CustomerContoller@login'); 
		Route::middleware('CustomerAuth')->group(function () {
			Route::match(['get', 'post'], '/logout','CustomerContoller@logout'); 
			Route::match(['get', 'post'], '/profile','CustomerContoller@profile'); 
			Route::match(['get', 'post'], '/purchase-order','CustomerContoller@purchaseOrder');
			Route::match(['get', 'post'], '/customer-info','CustomerContoller@customerinfo');

			Route::match(['get', 'post'], '/purchase-orders','CustomerContoller@purchaseorderListing');
			Route::match(['get', 'post'], '/employees','CustomerContoller@customerEmployees');
			Route::match(['get', 'post'], '/add-employee','CustomerContoller@addCustomerEmployee');
			Route::match(['get', 'post'], '/delete-employee','CustomerContoller@deleteCustomerEmp');
			Route::match(['get', 'post'], '/return-history','CustomerContoller@customer_return_history');

			Route::match(['get', 'post'], '/save-feedback','CustomerContoller@saveFeedback');
			Route::match(['get', 'post'], '/qcfs','CustomerContoller@qcfs');

			Route::match(['get', 'post'], '/get-debit-credit-account-of','CustomerContoller@getDebitCreditAccountOf');

			Route::match(['get', 'post'], '/delete-po','CustomerContoller@deletePO');
		});
	});


	Route::prefix('executive')->namespace('User')->group(function(){
		Route::match(['get', 'post'], '/login','ExecutiveController@login'); 
		Route::match(['get', 'post'], '/login-by-otp','ExecutiveController@loginByOtp'); 

		// ── OTP — no auth required ─────────────────────────────────────────────
	    Route::post('/dealer-otp/send',   'DealerOtpController@send');
	    Route::post('/dealer-otp/verify', 'DealerOtpController@verify');


		Route::middleware('CustomerAuth')->group(function () {
			Route::match(['get', 'post'], '/logout','ExecutiveController@logout'); 
			Route::match(['get', 'post'], '/logout-all-devices','ExecutiveController@logoutAllDevices'); 
			Route::match(['get', 'post'], '/profile','ExecutiveController@profile'); 

			Route::post('upload-face-images', 'ExecutiveController@uploadFaceImages');

			Route::match(['get', 'post'], '/update-hash-salt','ExecutiveController@updateHashSalt'); 
			Route::match(['get', 'post'], '/update-passcode-status','ExecutiveController@updatePasscodeStatus'); 
			Route::match(['get', 'post'], '/subordinate-profile','ExecutiveController@subordinateProfile'); 
			Route::match(['get', 'post'], '/update-password','ExecutiveController@updatePassword'); 
			Route::match(['get', 'post'], '/products','ExecutiveController@products'); 
			Route::match(['get', 'post'], '/customers','ExecutiveController@customers'); 
			Route::match(['get', 'post'], '/fetch-customers','ExecutiveController@fetchCustomers'); 
			Route::match(['get', 'post'], '/fetch-customers-grouped-by-users','ExecutiveController@fetchCustomersGroupedByUsers'); 
			Route::match(['get', 'post'], '/purchase-order','ExecutiveController@purchaseOrder'); 
			Route::match(['get', 'post'], '/purchase-orders','ExecutiveController@purchaseorderListing');

			/*
			 | Sample requests live in their own controller so the old and the new
			 | app can each have their own entry point. Both write the same
			 | sampling_requests rows — see SamplingRequestController.
			 */
			Route::match(['get', 'post'], '/create-sample-request','SamplingRequestController@createSampleRequest');

			Route::match(['get', 'post'], '/delete-sample-request','ExecutiveController@deleteSampleRequest');

			Route::match(['get', 'post'], '/samplings','ExecutiveController@samplings');

			// The new app's entry point: the same payload plus the dispatch party.
			Route::post('/create-sampling-request','SamplingRequestController@createSamplingRequest');
			Route::get('/sampling-requests','SamplingRequestController@samplingRequests');

			// Query thread on one request — readable always, postable only
			// while the request is pending or approved.
			Route::get('/sampling-requests/{id}/queries','SamplingRequestController@getQueries');
			Route::post('/sampling-requests/{id}/query','SamplingRequestController@sendQuery');

			/*
			 | Dispatched sample material and its receipt confirmation. The
			 | request's own status is untouched by this: receipt is a flag on
			 | the dispatched line, the same way is_ready is a flag inside
			 | approved — see SampleDispatchController.
			 */
			Route::get('/sample-dispatches','SampleDispatchController@dispatches');
			Route::post('/sample-dispatches/mark-received','SampleDispatchController@markReceived');

			/*
			 | Stock Transfer — one marketing employee hands free-sample stock
			 | to another, who accepts or refuses it. The fixed paths are
			 | declared before /{id} so they are not swallowed by it.
			 */
			Route::get('/stock-transfers/stock','StockTransferController@stock');
			Route::get('/stock-transfers/employees','StockTransferController@employees');
			Route::get('/stock-transfers/pending-approvals','StockTransferController@pendingApprovals');
			Route::get('/stock-transfers','StockTransferController@index');
			Route::post('/stock-transfers','StockTransferController@store');
			Route::get('/stock-transfers/{id}','StockTransferController@show');
			Route::post('/stock-transfers/{id}/approve','StockTransferController@approve');
			Route::post('/stock-transfers/{id}/decline','StockTransferController@decline');
			Route::post('/stock-transfers/{id}/cancel','StockTransferController@cancel');

			Route::match(['get', 'post'], '/market-products-info','ExecutiveController@marketProductsInfo');
			Route::match(['get', 'post'], '/delete-market-products-info/{id}','ExecutiveController@deleteMarketProductsInfo');

			Route::match(['get', 'post'], '/save-feedback','ExecutiveController@saveFeedback');

			Route::match(['get', 'post'], '/qcfs','ExecutiveController@qcfs');
			Route::match(['get', 'post'], '/update-qcfs-status','ExecutiveController@updateQcfsStatus');
			Route::match(['get', 'post'], '/update-qcfs-visit-type','ExecutiveController@updateQcfsVisitType');
			Route::match(['get', 'post'], '/feedback-reply','ExecutiveController@feedbackReply');
			Route::match(['get', 'post'], '/save-dvr','ExecutiveController@saveDvr');
			Route::match(['get', 'post'], '/upload-dvr-media','ExecutiveController@uploadDvrMedia');
			Route::match(['get', 'post'], '/dvrs','ExecutiveController@dvrs');
			Route::match(['get', 'post'], '/dvr/{id}','ExecutiveController@dvrInfo');
			Route::match(['get', 'post'], '/latest-dvr','ExecutiveController@latestDvr');

			Route::match(['get', 'post'], '/update-dvr-can-share','ExecutiveController@updateDvrCanShare');
			Route::match(['get', 'post'], '/delete-dvr/{id}','ExecutiveController@deleteDvr');
			Route::match(['get', 'post'], 'link-unlink-dvr-scheduler','ExecutiveController@linkUnlinkDvrScheduler');

			Route::match(['get', 'post'], '/linked-employees','ExecutiveController@linkedEmployees');
			Route::match(['get', 'post'], '/master-lists','ExecutiveController@masterlists');
			Route::match(['get', 'post'], '/save-customer-request','ExecutiveController@saveCustomerRequest');
			Route::match(['get', 'post'], '/v2-save-customer-request','ExecutiveController@v2saveCustomerRequest');
			Route::match(['get', 'post'], '/v3-save-customer-request','ExecutiveController@v3saveCustomerRequest');
			Route::match(['get', 'post'], '/customer-register-info','ExecutiveController@customerRegisterInfo');

			Route::match(['get', 'post'], '/customers-area-list','ExecutiveController@customersAreaList');
			Route::match(['get', 'post'], '/added-customer-requests','ExecutiveController@addedCustomerRequests');

			Route::match(['get', 'post'], '/return-history','ExecutiveController@return_history');
			Route::match(['get', 'post'], '/save-lost-sale-report','ExecutiveController@saveLostSaleReport');
			Route::match(['get', 'post'], '/lost-sale-reports','ExecutiveController@lostSaleReports');
			Route::match(['get', 'post'], '/edit-lost-sale-report','ExecutiveController@editLostSaleReport');
			Route::match(['get', 'post'], '/delete-lost-sale-report/{id}','ExecutiveController@deleteLostSaleReport');
			Route::match(['get', 'post'], '/material-approval-list','ExecutiveController@materialApprovalList');
			Route::match(['get', 'post'], '/products-free-sample-stock','ExecutiveController@productsFreeSampleStock');
			Route::match(['get', 'post'], '/sample-submission','ExecutiveController@sampleSubmission');
			Route::match(['get', 'post'], '/update-sample-submission-values','ExecutiveController@updateSampleSubmissionValues');
			Route::match(['get', 'post'], '/sample-in-transit-materials','ExecutiveController@sampleInTransitMaterials');
			Route::match(['get', 'post'], '/update-free-sample-material-delivery','ExecutiveController@updateFreeSampleMaterialDelivery');
			Route::match(['get', 'post'], '/sample-submission-list','ExecutiveController@sampleSubmissionList');
			Route::match(['get', 'post'], '/add-sample-submission-feedback','ExecutiveController@addSampleSubsmissionFeedback');
			Route::match(['get', 'post'], '/close-sample-submission','ExecutiveController@closeSampleSubmission');
			Route::match(['get', 'post'], '/return-sample-submission','ExecutiveController@returnSampleSubmission');
			Route::match(['get', 'post'], '/delete-sample-submission','ExecutiveController@deleteSampleSubmission');
			Route::match(['get', 'post'], '/sample-stock-adjustment','ExecutiveController@sampleStockAdjustment');
			Route::match(['get', 'post'], '/sample-stock-adjustment-logs','ExecutiveController@sampleStockAdjustmentLogs');
			Route::match(['get', 'post'], 'market-samples','ExecutiveController@marketSamples');
			Route::match(['get', 'post'], 'create-market-sample','ExecutiveController@createMarketSample');
			Route::match(['get', 'post'], 'edit-market-sample','ExecutiveController@editMarketSample');


			Route::match(['get', 'post'], 'complaint-samples','ExecutiveController@complaintSamples');
			Route::match(['get', 'post'], 'create-complaint-sample','ExecutiveController@createComplaintSample');
			Route::match(['get', 'post'], 'edit-complaint-sample','ExecutiveController@editComplaintSample');

			Route::match(['get', 'post'], 'schedulers','ExecutiveController@schedulers');
			Route::match(['get', 'post'], 'create-scheduler','ExecutiveController@createScheduler');
			Route::match(['get', 'post'], 'edit-scheduler','ExecutiveController@editScheduler');
			Route::match(['get', 'post'], 'update-scheduler-status','ExecutiveController@updateSchedulerStatus');
			Route::match(['get', 'post'], 'update-next-scheduler','ExecutiveController@updateNextScheduler');
			Route::match(['get', 'post'], 'delete-scheduler/{id}','ExecutiveController@deleteScheduler');


			Route::group(['prefix' => 'v2/schedulers'], function () {

			    // GET  /api/v2/schedulers
			    // GET  /api/v2/schedulers?date=2026-06-26
			    // GET  /api/v2/schedulers?date=2026-06-26&user_id=5&status=Open&related_to=dealer
			    Route::get('/',                        'SchedulersController@index');

			    // POST /api/v2/schedulers
			    Route::post('/',                       'SchedulersController@store');

			    // GET  /api/v2/schedulers/{id}
			    Route::get('{id}',                     'SchedulersController@show');

			    // POST /api/v2/schedulers/{id}
			    Route::post('{id}',                    'SchedulersController@update');

			    // DELETE /api/v2/schedulers/{id}
			    Route::delete('{id}',                  'SchedulersController@destroy');

			    // POST /api/v2/schedulers/{id}/status
			    Route::post('{id}/status',             'SchedulersController@updateStatus');

			    // POST /api/v2/schedulers/{id}/next-scheduler
			    Route::post('{id}/next-scheduler',     'SchedulersController@updateNextScheduler');

			});

			Route::match(['get', 'post'], 'trial-reports','ExecutiveController@trialReports');
			Route::match(['get', 'post'], 'create-trial-report','ExecutiveController@createTrialReport');
			Route::match(['get', 'post'], 'edit-trial-report','ExecutiveController@editTrialReport');
			Route::match(['get', 'post'], 'delete-trial-report/{id}','ExecutiveController@deleteTrialReport');
			Route::match(['get', 'post'], 'update-trial-report-status','ExecutiveController@updateTrialReportStatus');
			Route::match(['get', 'post'], 'generate-trial-report-pdf','ExecutiveController@generateTrialReportPdf');
			Route::match(['get', 'post'], 'update-trial-report-can-share','ExecutiveController@updateTrialReportCanShare');
			Route::match(['get', 'post'], 'link-dvr-trialreport','ExecutiveController@linkDvrTrial');
			Route::match(['get', 'post'], 'dealers','ExecutiveController@dealers');
			Route::match(['get', 'post'], 'feedback-histories','ExecutiveController@feedbackHistory');

			Route::match(['get', 'post'], 'customer-invoice-sales','ExecutiveController@customerInvoiceSales');
			Route::match(['get', 'post'], 'direct-customer-products/{customerid}','ExecutiveController@directCustomerProducts');
			Route::match(['get', 'post'], 'save-sales-projection','ExecutiveController@saveSalesProjection');
			Route::match(['get', 'post'], 'get-sales-projection','ExecutiveController@getSalesProjections');
			Route::match(['get', 'post'], 'get-monthly-projection-status','ExecutiveController@getMonthlyProjectionStatus');
			Route::match(['get', 'post'], 'update-sales-projection-action','ExecutiveController@updateSalesProjectionAction');
			Route::match(['get', 'post'], 'update-customer-latitude-longitude','ExecutiveController@updateCustomerLatitudeLongitude');
			//Attendance Routes
			Route::match(['get', 'post'], 'mark-attendance','ExecutiveController@markAttendance');
			Route::match(['get', 'post'], 'mark-emergency-leave','ExecutiveController@markEmergencyLeave');
			Route::match(['get', 'post'], 'attendance-list','ExecutiveController@attendanceList');
			Route::match(['get', 'post'], 'leave-request','ExecutiveController@leaveRequest');
			Route::match(['get', 'post'], 'holiday-by-years','ExecutiveController@holidaysByYears');


			Route::post('customer-contact/send-otp', 'ExecutiveController@sendOtpForCustomerContact');
			Route::post('customer-contact/create', 'ExecutiveController@createCustomerContact');
			Route::post('customer-contact/update', 'ExecutiveController@updateCustomerContact');
			Route::post('customer-contact/verify-otp-existing', 'ExecutiveController@verifyExistingContactOtp');
			Route::post('customer-contact/list', 'ExecutiveController@getCustomerContacts');
			Route::post('deactivate-customer-contact', 'ExecutiveController@deactivateCustomerContact');

			Route::post('user-products', 'ExecutiveController@getUserProducts');
			Route::post('update-user-products', 'ExecutiveController@updateUserProducts');
			Route::get('download-app-manual-pdf', 'ExecutiveController@downloadAppManualPdf');
			Route::get('app-manual', 'ExecutiveController@getAppManual');


			Route::get('daily-activity', 'DailyActivityController@index');

			// --- App Role Assignment Routes ---
	        Route::post('roles/get', 'AppRoleAssignmentController@getUserAppRoles');
	        Route::post('roles/save', 'AppRoleAssignmentController@saveAppRoles');
			
			Route::group(['prefix' => 'v3'], function () {

			    // Same payload as v2 dvr/trial/add, but every `products` entry is
			    // an object: { product_id, qty, batch_ref }. Each line consumes
			    // that qty of the employee's stock out of the batch it names,
			    // and batch_ref is mandatory — no batch, no movement.
			    Route::post('dvr/trial/add', 'DvrController@addTrialV3');

			    // The trial's own details only. The product lines are left
			    // exactly as they are, so no stock moves here; add or remove a
			    // line by deleting the trial and adding it again.
			    Route::post('dvr/trial/update', 'DvrController@updateTrialV3');

			});

			Route::group(['prefix' => 'v2'], function () {

			    Route::get('dvrs', 'DvrController@dvrs');

			    Route::post('dvr/save', 'DvrController@saveDvr');

			    Route::post('dvr/trial/add', 'DvrController@addTrial');

    			Route::post('dvr/trial/update', 'DvrController@updateTrial');

    			Route::post('dvr/trial/delete', 'DvrController@deleteTrial');

			    Route::post('dvr/contacts/add', 'DvrController@addContacts');

			    Route::post('dvr/attachment/add', 'DvrController@addAttachment');
			    
			    Route::post('dvr/attachment/delete', 'DvrController@deleteAttachment');

			    Route::post('dvr/delete', 'DvrController@deleteDvr'); 

			    Route::get('dvr/detail/{id}', 'DvrController@dvrDetail');

			    // Admin query thread on one DVR. The employee can read it and
			    // respond, but only once an admin has raised a query.
			    Route::get('dvr/{id}/queries', 'DvrController@getQueries');
			    Route::post('dvr/{id}/query',  'DvrController@sendQuery');

			    Route::get('dvr/latest', 'DvrController@latestDvr');

			    // On Site / Off Site counts (visit_recorded) for a month.
			    // month & year optional — default to the current month/year.
			    Route::post('dvr/visit-recorded-count', 'DvrController@visitRecordedCount');

			    Route::post('trials/by-days', 'DvrController@trialsByDays');

			    Route::post('dvr/trial/link', 'DvrController@linkTrial');
			    
			    Route::post('dvr/trial/unlink', 'DvrController@unlinkTrial');


			    Route::match(['get', 'post'], 'direct-customer-products/{customerid}','ExecutiveController@v2directCustomerProducts');


			    /*Attendance Routes*/
			    Route::post('attendance/in',                  'AttendanceController@markIn');
			    Route::post('attendance/out',                 'AttendanceController@markOut');
			    Route::get('attendance/list',                 'AttendanceController@attendanceList');
			    Route::get('attendance/detail/{id}',          'AttendanceController@attendanceDetail');
			    Route::get('attendance/summary',              'AttendanceController@summary');
			    Route::post('attendance/leave/apply',         'AttendanceController@applyLeave');
			    Route::post('attendance/leave/cancel',        'AttendanceController@cancelLeave');
			    Route::get('attendance/leaves',               'AttendanceController@leaveList');
			    Route::get('attendance/leave-types',          'AttendanceController@leaveTypes');
			    Route::get('attendance/quota',                'AttendanceController@leaveQuota');
			    Route::get('attendance/holidays',             'AttendanceController@holidays');
			    Route::get('attendance/calendar',             'AttendanceController@calendar');
			    Route::post('attendance/weekly-off/use',      'AttendanceController@useCompOff');
			    Route::get('attendance/weekly-off/available', 'AttendanceController@availableCompOffs');


			    

			});
			Route::prefix('expenses')->group(function () {
			    Route::get('categories', 'ExpenseController@categories');
			    Route::get('list', 'ExpenseController@index'); // Can take ?month=3&year=2026
			    Route::post('save', 'ExpenseController@save');

			    // New Routes
			    Route::post('update/{id}', 'ExpenseController@update'); 
			    Route::delete('delete/{id}', 'ExpenseController@destroy');

			        // ---- NEW: Query routes ----
			    Route::get('/{id}/queries',  'ExpenseController@getQueries');  // fetch all queries
			    Route::post('/{id}/query',   'ExpenseController@sendQuery');   // send a query
			    Route::post('/{id}/mark-read','ExpenseController@markQueriesRead');
			});

			Route::group(['prefix' => 'work-notes'], function () {

			    // GET  /api/work-notes
			    // GET  /api/work-notes?month=4&year=2026&user_id=12&related_to=dealer&dealer_id=16
			    Route::get('/',        'WorkNotesController@index');

			    // POST /api/work-notes  (multipart/form-data)
			    Route::post('/',       'WorkNotesController@store');

			    // GET  /api/work-notes/{id}
			    Route::get('{id}',     'WorkNotesController@show');

			    // POST /api/work-notes/{id}  (use POST + _method=PUT for multipart file uploads)
			    Route::post('{id}',    'WorkNotesController@update');

			    // DELETE /api/work-notes/{id}
			    Route::delete('{id}',  'WorkNotesController@destroy');

			    // DELETE /api/work-notes/{id}/attachments/{attachmentId}
			    Route::delete('{id}/attachments/{attachmentId}', 'WorkNotesController@destroyAttachment');

			});

			// ── Dealer Evaluation ─────────────────────────────────────────────────
	        Route::get('/dealer-evaluation-questions','NewDealerEvaluationController@formQuestions');            // List
	        Route::get('/dealer-evaluations','NewDealerEvaluationController@index');            // List
	        Route::post('/dealer-evaluations','NewDealerEvaluationController@store');            // Create
	        Route::get('/dealer-evaluations/{id}',                              'NewDealerEvaluationController@show');             // Detail (by evaluation id)
	        Route::post('/dealer-evaluations/dealer/{dealerId}',                'NewDealerEvaluationController@update');           // Edit (by dealer id)
	        Route::post('/dealer-evaluations/attachment/{attachmentId}/delete', 'NewDealerEvaluationController@deleteAttachment'); // Delete Attachment


	         // Meta MUST come before {id} style routes to avoid being swallowed
		    Route::get('price-requests/meta',  'PriceRequestController@meta');
		    Route::get('price-requests',       'PriceRequestController@index');
		    Route::post('price-requests',      'PriceRequestController@store');
		});
	});
});