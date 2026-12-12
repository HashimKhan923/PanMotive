<?php
// Real Stripe TEST-mode run of every payment flow. Everything in the database is rolled back.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Enums\OrderStatus as S; use App\Models\{User,Product,Order,OrderItem,SellerProfile,Category,CardDispute,MembershipPayment,ReturnRequest};
use App\Services\Payments as P; use Illuminate\Support\Str; use Illuminate\Support\Facades\{DB,Auth,Cache,Notification,Mail,Queue,Bus,Http};

$secret=(string)config('services.stripe.secret');
if(!str_starts_with($secret,'sk_test_')){echo "NOT A TEST KEY - stopped\n";exit(1);}
config(['cache.default'=>'array','session.driver'=>'array','scout.driver'=>'null','scout.queue'=>false,'logging.default'=>'stderr','services.anthropic.key'=>null,'services.stripe.webhook_secret'=>'whsec_run']);
Cache::setDefaultDriver('array');
App\Support\Heartbeat::$directory=sys_get_temp_dir().'/pm-e2e-beats'; // never touch the site's own "last webhook" marker
Notification::fake(); Mail::fake(); Queue::fake(); Http::preventStrayRequests(); Http::fake();
$st=new Stripe\StripeClient($secret);
$pass=0;$fail=0;
function ok($c,$m){global $pass,$fail;$c?$pass++:$fail++;echo $c?"  PASS ":"  FAIL ",$m,"\n";}
function step($n,$f){global $fail;echo "\n$n\n";try{$f();}catch(Throwable $e){$fail++;echo "  FAIL threw ",get_class($e),': ',preg_replace('/(sk|pk|rk|whsec)_\w+/','[key]',$e->getMessage()),' @',basename($e->getFile()),':',$e->getLine(),"\n";}}
function hook($type,$obj){$p=json_encode(['id'=>'evt_'.Str::random(14),'object'=>'event','type'=>$type,'data'=>['object'=>$obj->toArray()]]);$t=time();
 $r=Illuminate\Http\Request::create('/webhooks/stripe','POST',[],[],[],['HTTP_STRIPE_SIGNATURE'=>"t=$t,v1=".hash_hmac('sha256',"$t.$p",'whsec_run'),'CONTENT_TYPE'=>'application/json'],$p);
 return app(App\Http\Controllers\Webhooks\StripeWebhookController::class)->handle($r)->getStatusCode();}
$refunded=fn($o)=>collect($st->refunds->all(['payment_intent'=>$o->stripe_payment_intent_id])->data)->sum('amount')/100;
$transfers=fn($o)=>collect($st->transfers->all(['transfer_group'=>'order_'.$o->id])->data);

DB::beginTransaction();
try{
 $tag=Str::lower(Str::random(6));
 $mk=fn($w=0)=>tap(User::create(['name'=>'Stripe Test','email'=>'t'.Str::lower(Str::random(8)).'@example.com','password'=>Str::random(20),'wallet_balance'=>$w]),fn($u)=>$u->forceFill(['email_verified_at'=>now()])->save())->fresh();
 $seller=$mk();$seller->assignRole('seller');
 $profile=SellerProfile::create(['user_id'=>$seller->id,'business_name'=>'Stripe Test '.$tag,'business_type'=>'llc','status'=>'approved','slug'=>'st-'.$tag]);
 $product=Product::withoutSyncingToSearch(fn()=>Product::create(['seller_id'=>$seller->id,'category_id'=>Category::value('id'),'title'=>'Stripe test part '.$tag,'slug'=>'st-'.$tag,'price'=>40,'quantity'=>100,'status'=>'active','weight_lbs'=>3]));
 $addr=['name'=>'Test Buyer','line1'=>'1 Main St','city'=>'Austin','state'=>'TX','postal_code'=>'78701','country'=>'US','phone'=>'5125550100'];
 $checkout=function($buyer,$credits=false)use($product,$addr){Auth::setUser($buyer);app()->forgetInstance(App\Services\Cart\CartService::class);$cart=new App\Services\Cart\CartService;$cart->add($product->id,1);
   $svc=app(App\Services\Orders\CheckoutService::class);$o=$svc->place($cart,$buyer,$addr,null,$credits);$i=$svc->pay($o);return [$o->fresh('items'),$i];};
 $card=fn($id,$pm='pm_card_visa')=>$st->paymentIntents->confirm($id,['payment_method'=>$pm,'return_url'=>'https://panmotive.com/']);
 $sync=fn($o)=>app(P\OrderPaymentSync::class)->check($o->fresh());
 $paidOrder=function($pm='pm_card_bypassPending',$credits=false,$buyer=null)use($checkout,$card,$sync,$mk){[$o,$i]=$checkout($buyer??$mk(),$credits);$card($i->id,$pm);$sync($o);return $o->fresh('items');};

 step('1. Checkout, card paid, buyer returns to the site',function()use($checkout,$card,$sync,$mk,$st){
  [$o,$i]=$checkout($mk()); ok($i->amount===(int)round($o->total*100),"Stripe amount matches order total \${$o->total}"); ok($sync($o)==='unpaid'&&$o->fresh()->status===S::Placed,'not paid before the card is charged');
  $card($i->id); ok($sync($o)==='paid'&&$o->fresh()->status===S::Paid,'order is Paid'); ok($o->fresh()->items->every(fn($x)=>$x->status===S::Paid),'lines are Paid');
  $u=$o->fresh()->updated_at; ok(hook('payment_intent.succeeded',$st->paymentIntents->retrieve($i->id))===200&&$o->fresh()->updated_at==$u,'webhook arriving afterwards changes nothing');});
 step('2. Checkout, paid through the webhook only',function()use($checkout,$card,$mk,$st){[$o,$i]=$checkout($mk());$card($i->id);hook('payment_intent.succeeded',$st->paymentIntents->retrieve($i->id));ok($o->fresh()->status===S::Paid,'order is Paid');});
 step('3. Declined card, then a good card on the same order',function()use($checkout,$card,$mk,$st,$sync){[$o,$i]=$checkout($mk());
  $d=false;try{$card($i->id,'pm_card_visa_chargeDeclined');}catch(Stripe\Exception\CardException $e){$d=true;} ok($d,'Stripe declined it'); ok(hook('payment_intent.payment_failed',$st->paymentIntents->retrieve($i->id))===200&&$o->fresh()->status===S::Placed,'order stays open');
  $again=app(P\CheckoutPaymentService::class)->intentFor($o->fresh()); ok($again->id===$i->id,'same payment reused, no second charge'); $card($again->id); ok($sync($o)==='paid','paid with the second card');});
 step('4. Seller cancels before shipping',function()use($paidOrder,$refunded,$seller){$o=$paidOrder();$r=app(App\Services\Orders\OrderCancellationService::class)->cancel($o->items[0],array_key_first(App\Services\Orders\OrderCancellationService::REASONS),null,$seller);
  ok(abs($refunded($o)-$o->total)<0.001,"full \${$o->total} incl. \${$o->shipping_total} shipping refunded on Stripe (\$".$refunded($o).')'); ok($o->fresh()->status===S::Cancelled,'order cancelled');});
 step('5. Order part-paid with store credit, then refunded',function()use($paidOrder,$refunded,$mk,$seller){$b=$mk(20);$o=$paidOrder('pm_card_visa',true,$b);ok((float)$o->credits_used===20.0&&(float)$b->fresh()->wallet_balance===0.0,'credit used $20, card paid $'.$o->total);
  app(App\Services\Orders\OrderCancellationService::class)->cancel($o->items[0],array_key_first(App\Services\Orders\OrderCancellationService::REASONS),null,$seller);
  ok(abs($refunded($o)-$o->total)<0.02&&abs($b->fresh()->wallet_balance-20)<0.02,'card part back on card ($'.$refunded($o).'), credit part back in wallet ($'.$b->fresh()->wallet_balance.')');});
 step('6. Paid after it was cancelled as unpaid',function()use($checkout,$card,$mk,$st,$refunded){[$o,$i]=$checkout($mk());$card($i->id);$o->update(['status'=>S::Cancelled]);hook('payment_intent.succeeded',$st->paymentIntents->retrieve($i->id));ok(abs($refunded($o)-$o->total)<0.001,'money sent straight back');});

 step('7. Seller connects Stripe',function()use($seller,$profile,$st){$svc=app(P\StripeConnectService::class);$id=$svc->createConnectedAccount($seller,$profile);ok(str_starts_with($id,'acct_'),'Express account created');
  ok(str_contains($svc->generateOnboardingLink($id),'connect.stripe.com'),'onboarding link works');ok($svc->isOnboardingComplete($id)===false,'not marked complete before onboarding');try{$st->accounts->delete($id);}catch(Throwable){}});
 $acct=null;
 // Card money is pending for days even in test mode; this test card makes $500 available at once, for the instant payout.
 $st->paymentIntents->create(['amount'=>50000,'currency'=>'usd','payment_method'=>'pm_card_bypassPending','payment_method_types'=>['card'],'confirm'=>true,'description'=>'test balance']);
 step('   Fully verified test seller for payouts',function()use($st,$profile,&$acct){
  $a=$st->accounts->create(['type'=>'custom','country'=>'US','email'=>'seller@example.com','business_type'=>'individual','capabilities'=>['card_payments'=>['requested'=>true],'transfers'=>['requested'=>true]],
   'business_profile'=>['mcc'=>'5533','url'=>'https://panmotive.com','product_description'=>'auto parts'],'individual'=>['first_name'=>'Test','last_name'=>'Seller','email'=>'seller@example.com','phone'=>'0000000000','dob'=>['day'=>1,'month'=>1,'year'=>1901],'id_number'=>'000000000','ssn_last_4'=>'0000','address'=>['line1'=>'address_full_match','city'=>'Austin','state'=>'TX','postal_code'=>'78701','country'=>'US']],
   'tos_acceptance'=>['date'=>time(),'ip'=>'8.8.8.8'],'external_account'=>'btok_us_verified']);$acct=$a->id;
  for($n=0;$n<60;$n++){$a=$st->accounts->retrieve($a->id);if($a->charges_enabled&&($a->capabilities->transfers??'')==='active')break;sleep(3);}
  ok($a->charges_enabled&&$a->capabilities->transfers==='active','Stripe approved the test seller');if(!$a->charges_enabled)echo '   why: ',json_encode([$a->requirements->disabled_reason,$a->requirements->currently_due,$a->requirements->pending_verification,array_map(fn($e)=>$e->code.': '.$e->reason,$a->requirements->errors??[])]),"\n";
  $profile->update(['stripe_account_id'=>$a->id,'stripe_onboarding_complete'=>false]);hook('account.updated',$a);ok((bool)$profile->fresh()->stripe_onboarding_complete,'account.updated webhook marks onboarding complete');});
 App\Models\SellerVerification::unguarded(function()use($seller){try{App\Models\SellerVerification::create(['seller_id'=>$seller->id,'status'=>'approved']);}catch(Throwable $e){config(['marketplace.kyc.enforce_payouts'=>false]);}});
 $release=fn($it)=>app()->call([new App\Jobs\ReleaseSellerPayout($it->id),'handle']);
 $deliver=function($o){$o->items()->update(['status'=>S::Delivered,'delivered_at'=>now(),'shipped_at'=>now()->subDays(2)]);return $o->fresh('items')->items[0];};

 step('8. Delivered: seller paid',function()use($paidOrder,$deliver,$release,$transfers,$acct){$o=$paidOrder();$it=$deliver($o);$release($it);$t=$transfers($o);
  ok($t->count()===1&&$t[0]->amount===(int)round($it->seller_payout_amount*100)&&$t[0]->destination===$acct,"transfer \${$it->seller_payout_amount} of \${$it->line_total} (fee kept \${$it->platform_fee_amount})");
  ok((bool)($t[0]->source_transaction??null),'payout tied to the buyer payment, no balance needed');
  ok($it->fresh()->status===S::PayoutReleased,'line marked paid out');$release($it);ok($transfers($o)->count()===1,'running it twice pays once');ok((float)$o->buyer->fresh()->wallet_balance>0,'buyer cashback $'.$o->buyer->fresh()->wallet_balance);});
 step('9. Return after the seller was paid',function()use($paidOrder,$deliver,$release,$transfers,$refunded,$seller){$o=$paidOrder();$it=$deliver($o);$release($it);
  $it=$it->fresh();$r=ReturnRequest::create(['order_item_id'=>$it->id,'user_id'=>$o->buyer_id,'reason'=>'other','status'=>'requested']);$svc=app(App\Services\Orders\ReturnService::class);$svc->act($r,'approve',$seller);$svc->act($r->fresh(),'receive',$seller);$amt=$svc->act($r->fresh(),'refund',$seller);
  ok(abs($refunded($o)-$amt)<0.001,"buyer refunded \$$amt on the card");$t=$transfers($o)[0];ok($t->amount_reversed===$t->amount,'seller payout pulled back $'.($t->amount_reversed/100));ok((float)$o->buyer->fresh()->wallet_balance===0.0,'cashback taken back');ok($it->fresh()->status===S::Refunded,'line Refunded');});
 step('10. Instant payout',function()use($paidOrder,$transfers,$release,$deliver){$o=$paidOrder();$o->items()->update(['status'=>S::Shipped,'shipped_at'=>now()]);$it=$o->fresh('items')->items[0];$a=app(P\InstantPayoutService::class)->advance($it);$t=$transfers($o);
  ok($t->count()===1&&$t[0]->amount===(int)round($a->net_paid*100),"advance \${$a->net_paid} sent (fee \${$a->fee})");$it=$deliver($o);$release($it);ok($transfers($o)->count()===1&&$a->fresh()->status==='recouped','no second payout after delivery');});
 foreach(['won'=>'winning_evidence','lost'=>'losing_evidence'] as $want=>$ev) step("11. Chargeback, $want",function()use($want,$ev,$checkout,$card,$sync,$mk,$deliver,$release,$transfers,$st){
  [$o,$i]=$checkout($mk());$card($i->id,'pm_card_createDispute');$sync($o);$it=$deliver($o);$d=null;for($n=0;$n<15&&!$d;$n++){$d=$st->disputes->all(['payment_intent'=>$i->id])->data[0]??null;if(!$d)sleep(2);}
  ok((bool)$d,'Stripe opened the dispute');hook('charge.dispute.created',$d);$release($it);ok($transfers($o)->count()===0,'seller payout held');
  sleep(5);for($k=0;$k<5;$k++)try{$st->disputes->update($d->id,['evidence'=>['uncategorized_text'=>$ev],'submit'=>true]);break;}catch(Stripe\Exception\RateLimitException){sleep(4);}for($n=0;$n<30;$n++){$d=$st->disputes->retrieve($d->id);if(in_array($d->status,['won','lost']))break;sleep(3);}
  ok($d->status===$want,"Stripe closed it: {$d->status}");hook('charge.dispute.closed',$d);$release($it->fresh());
  ok($transfers($o)->count()===($want==='won'?1:0),$want==='won'?'payout released':'payout stays held');});

 $cards=fn()=>app(P\SavedCardService::class);
 $saveCard=function($u,$pm)use($cards,$st){$si=$cards()->createSetupIntent($u);$si=$st->setupIntents->confirm($si->id,['payment_method'=>$pm,'return_url'=>'https://panmotive.com/']);hook('setup_intent.succeeded',$si);return $u->fresh();};
 $subs=app(App\Services\Subscriptions\SubscriptionService::class);
 $attach=function($u,$pm)use($cards,$st){$c=$cards()->customerId($u);$m=$st->paymentMethods->attach($pm,['customer'=>$c]);$cards()->remember($u,$m->id);return $u->fresh();};
 step('12. Subscribe & Save with a saved card',function()use($mk,$saveCard,$subs,$product,$addr,$st){$u=$saveCard($mk(),'pm_card_visa');ok($u->pm_last_four==='4242','card saved, shows 4242');
  $o=$subs->placeOrder($subs->create($u,$product,['interval_days'=>30,'shipping_address'=>$addr]))->fresh();ok($o->status===S::Paid&&$st->paymentIntents->retrieve($o->stripe_payment_intent_id)->amount_received===(int)round($o->total*100),"repeat order charged \${$o->total} automatically");});
 foreach(['declined'=>'pm_card_chargeCustomerFail','needs bank approval (3-D Secure)'=>'pm_card_authenticationRequired'] as $n=>$pm) step("13. Subscribe & Save, saved card $n",function()use($pm,$mk,$attach,$subs,$product,$addr,$card,$sync){$u=$attach($mk(),$pm);$o=$subs->placeOrder($subs->create($u,$product,['interval_days'=>30,'shipping_address'=>$addr]))->fresh();
  ok($o->status===S::Placed,'order waits unpaid');$i=app(P\CheckoutPaymentService::class)->intentFor($o);$card($i->id);ok($sync($o)==='paid','buyer can then pay it on the pay page');});
 step('14. Membership by card, then automatic renewal',function()use($mk,$card,$st){$u=$mk();$m=app(App\Services\Membership\MembershipService::class);$i=$m->startCardPayment($u);$i=$card($i->id);hook('payment_intent.succeeded',$i);hook('payment_intent.succeeded',$i);$u=$u->fresh();
  ok($m->isActive($u)&&$u->plus_until->lt(now()->addMonths($m->termMonths())->addDay()),'active for one term, not two');ok($u->pm_last_four==='4242','card kept for renewal');
  $u->update(['plus_until'=>now()->addHours(5)]);$rm=new ReflectionMethod($m,'renew');ok($rm->invoke($m,$u->fresh())===true&&$u->fresh()->plus_until->gt(now()->addMonths(11)),'renewed by charging the saved card');ok($rm->invoke($m,$u->fresh())===false,'not charged twice');});
 step('15. Remove saved card',function()use($mk,$saveCard,$cards){$u=$saveCard($mk(),'pm_card_visa');$cards()->forget($u);ok(!$cards()->hasCard($u->fresh()),'card removed');ok($cards()->chargeSaved($u->fresh(),1000,[],'x')===null,'cannot be charged any more');});
 step('16. Ad credit',function()use($seller,$profile){$s=app(App\Services\Seller\AdCreditPurchaseService::class);$url=$s->start($seller,null,25);ok(str_starts_with($url,'https://checkout.stripe.com/'),'Stripe payment page opens');$p=App\Models\AdCreditPurchase::where('seller_id',$seller->id)->latest('id')->first();$s->fulfil($p->stripe_session_id);ok($p->fresh()->status==='pending','no credit before payment');});
 if($acct)try{$st->accounts->delete($acct);}catch(Throwable){}
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
echo "\nRESULT: $pass passed, $fail failed\nleftover test rows: ",User::where('email','like','t________@example.com')->where('name','Stripe Test')->count(),"\n";
