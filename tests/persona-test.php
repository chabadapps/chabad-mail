<?php
// Fields, checks, templates, preview = sent, in a TEST copy only (it deletes the tracked emails there). php tests/persona-test.php <run folder>
$R=$argv[1]; $_SERVER['REQUEST_URI']='/cron.php'; $_SERVER['HTTP_HOST']='127.0.0.1'; $_SERVER['REMOTE_ADDR']='127.0.0.1';
define('CBM_SA_DIR',$R); define('CBM_SA_CRON',true); define('CBM_SA_PLUGIN',$R.'/cb-mail'); require $R.'/sa/boot.php'; global $wpdb;
wp_set_current_user(1);
function ok($c,$m,$x=null){ echo $c?'PASS ':'FAIL ',$m; if(!$c&&$x!==null) echo '  got: ',is_string($x)?$x:json_encode($x,JSON_UNESCAPED_UNICODE); echo "\n"; }
$all=$wpdb->get_results('SELECT id,email,first,last,title,birth FROM '.cbm_book_t().' ORDER BY id',ARRAY_A); $E=array_column($all,'email');
cbm_persona_save($E[0],array('preferred'=>'Dovi','spouse'=>'Sarah','greeting'=>'Dear David and Sarah,','hebrew'=>'דוד','family'=>'The Cohen Household'));
cbm_book_save($E[0],array('gift_date'=>'2026-03-05','gift_amount'=>'$1,800'));
$p=cbm_persona($E[0]); $v=cbm_persona_vals($p);
ok($v['greeting']==='Dear David and Sarah','custom greeting, comma stripped',$v); ok($v['family_name']==='Cohen family','family',$v); ok($v['donation_amount']==='$1,800'&&$v['donation_date']==='March 5, 2026','gift',$v); ok($v['birthday']!=='','bday '.$v['birthday']);
$who=function($i)use($all){$a=$all[$i];return array('email'=>$a['email'],'first'=>$a['first']?:'friend','last'=>$a['last'],'title'=>$a['title'],'name'=>trim($a['first'].' '.$a['last']));};
$F=function($s,$i)use($who){return cbm_fill($s,$who($i),false);};
foreach(array(1,3,5,6,9) as $i) echo '   ',$E[$i],' [',$all[$i]['title'],'] → ',$F('{greeting}, | {preferred_name} | {spouse_name|your family} | {organization|-}',$i),"\n";
ok($F('Dear {greeting},',3)==='Dear Rabbi '.$all[3]['first'].',','rabbi greeting',$F('Dear {greeting},',3));
ok($F('Hi {first_name},',3)==='Hi Rabbi '.$all[3]['first'].',','old rule kept',$F('Hi {first_name},',3));
ok($F('{first_name|neighbor}',6)==='neighbor','words when first name empty',$F('{first_name|neighbor}',6));
$x=cbm_fill('{greeting}, x {donation_amount} {spouse_name|all}',array('first'=>'everyone','name'=>'everyone'),false); ok($x==='Hello everyone, x  all'||$x==='Hello everyone, x all','shared: '.$x);
cbm_persona_save($E[2],array('spouse'=>'<b>x</b> {first_name} & "Q"')); $x=cbm_fill('{spouse_name}',$who(2),true); ok(false===strpos($x,'<b>'),'escaped: '.$x);
$ppl=array_map(function($a){return array('email'=>$a['email'],'name'=>'');},$all);
$C=function($s,$h,$sep=true,$n=30)use($ppl){return cbm_check_fill('test@example.org',array_slice($ppl,0,$n),$s,$h,$sep);};
$show=function($t,$r){echo "-- $t → ",cbm_check_line($r),"\n"; foreach(array_slice($r,0,6) as $i) echo '     ',$i['level'],' ',$i['code'],' ',$i['email'],' ',$i['text'],"\n";};
$show('clean',$C('Hi','<div>{greeting},</div><div>Hello from us</div>'));
$show('typo',$C('Hi {frist_name}','<div>Hi {First Name}, {foo bar} {{first_name}}</div>'));
$show('split',$C('x','<div>Hi {first_<b>name</b>},</div>'));
$show('dear title last',$C('x','<div>Dear {title} {last_name},</div>'));
$show('dr dr',$C('x','<div>Dear Dr. {title} {last_name},</div>'));
$show('friend',$C('x','<div>Hi {first_name} {last_name},</div>'));
$show('shared private',$C('x','<div>Dear {first_name}, your {donation_amount}</div>',false,3));
$show('missing',$C('x','<div>{greeting}, {spouse_name}</div>',true,4));
$show('safe',$C('x','<div>{greeting}, {spouse_name|you}</div>',true,4));
$show('blank',$C('x','<div>{greeting}, see you [date] at [time] [sic]</div>',true,4));
$show('fixed',$C('x','<div>Hi Sarah,</div>',true,9));
$show('wrong',$C('x','<div>Hi Sarah,</div>',true,1)); $show('right nick',$C('x','<div>Hi Dave,</div>',true,1)); $show('generic',$C('x','<div>Dear friends,</div>',true,9)); $show('hello',$C('x','<div>Hello,</div><div>text</div>',true,9));
$show('quoted',$C('x','<div>Hi {first_name},</div><div class="cbm-quote">On x wrote: {spouse_name} {zzz_name}</div>',true,2));
cbm_persona_forget(); $q=$wpdb->get_row('SHOW SESSION STATUS LIKE "Questions"',ARRAY_A)['Value']; $t=microtime(1); $C('Hi {first_name}','<div>{greeting}, {spouse_name|x} {family_name}</div>'); foreach($ppl as $i=>$x) $F('{greeting} {family_name}',$i); echo 'queries for 30: ',$wpdb->get_row('SHOW SESSION STATUS LIKE "Questions"',ARRAY_A)['Value']-$q,'  ms ',round((microtime(1)-$t)*1000),"\n";
$bt=cbm_t(); $from=function($sub,$html,$i)use($wpdb,$bt,$all){ $wpdb->insert($bt['b'],array('sent_by'=>1,'from_header'=>'x','subject'=>$sub,'body_html'=>$html,'links'=>'[]','attachments'=>'[]','created_at'=>gmdate('Y-m-d H:i:s')));$b=$wpdb->insert_id;$wpdb->insert($bt['m'],array('batch_id'=>$b,'kind'=>'to','token'=>wp_generate_password(20,false),'contact_id'=>1,'email'=>$all[$i]['email'],'name'=>trim($all[$i]['first'].' '.$all[$i]['last']),'status'=>'sent','sent_at'=>gmdate('Y-m-d H:i:s')));$r=new WP_REST_Request('POST');$r->set_param('batch',$b);return cbm_tpl_r_from($r);};
print_r($from('Re: Shabbat dinner','<div>Hi David,</div><div><br></div><div>David Cohen, so good to see you David and Sarah.</div><div><br></div><div class="cbm-sig">Rabbi <div>x</div></div><div><br></div><div class="cbm-quote">On … <blockquote>old</blockquote></div>',0));
print_r($from('Thank you','<div>Dear Dr. '.$all[1]['last'].',</div><div>Thanks for $180.</div><div class="gmail_quote">q</div>',1)); print_r($from('Hi {first_name}','<div>{greeting}, <a href="{unsubscribe}">u</a></div>',1));
ok(count(cbm_tpl_starters())>=15,'starters '.count(cbm_tpl_starters()));
foreach(cbm_tpl_starters() as $s){ $is=array_filter(cbm_check_fill('test@example.org',array($ppl[1],$ppl[2]),$s['subject'],$s['html'],true),function($i){return 'blank'!==$i['code'];}); if($is) echo 'STARTER ',$s['name'],' ',json_encode(array_values($is),JSON_UNESCAPED_UNICODE),"\n"; preg_match_all('/\[([^\]]+)\]/',$s['subject'].$s['html'],$m); foreach($m[1] as $b) if(!in_array($b,CBM_BLANKS,true)) echo "BLANK missing: $b\n"; }
update_option('cbm_templates',array('old1'=>array('id'=>'old1','name'=>'Old','subject'=>'s','html'=>'<p>x</p>','updated'=>'x')),false); $L=cbm_tpl_r_list(); ok(($L['items'][0]['cat']??'')==='general','old template → general',$L['items']); update_option('cbm_templates',array(),false);
list($rows,$err)=cbm_book_csv_rows("Email,First name,Family name,Household name,Preferred name,Spouse,Greeting,Last donation date,Last donation amount\nzz@example.org,Ann,Lee,Lee family,Annie,Bob,\"Hi Annie,\",2026-01-02,\$36.50"); cbm_book_save($rows[0][0],$rows[0][1]); $z=cbm_book_get('zz@example.org'); ok($z['last']==='Lee'&&$z['family']==='Lee family'&&$z['greeting']==='Hi Annie'&&$z['gift_amount']==='36.50','csv',$z);
$csv=cbm_r_book_export(); $cs=is_array($csv)?($csv['csv']??json_encode($csv)):''; ok(false!==strpos($cs,'Annie'),'export',substr($cs,0,200)); list($r2,$e2)=cbm_book_csv_rows($cs); foreach($r2 as $x) if('zz@example.org'===$x[0]) ok($x[1]['gift_amount']==='36.50'&&$x[1]['spouse']==='Bob'&&$x[1]['last']==='Lee','round trip',$x);
cbm_signal_add('outcome',array('type'=>'donation','source'=>'t','ext_id'=>uniqid(),'email'=>$E[0],'amount'=>54,'currency'=>'USD','batch_id'=>1)); cbm_persona_forget(); $x=cbm_persona_vals(cbm_persona($E[0])); ok($x['donation_amount']==='$54','newer confirmed donation',$x);
// preview and real send
$rq=function($a){$r=new WP_REST_Request('POST'); $r->set_body_params($a); return $r;};
$J=function($i,$k='to')use($all){return array('email'=>$all[$i]['email'],'name'=>trim($all[$i]['first'].' '.$all[$i]['last']));};
$html='<div>{greeting},</div><div>Hi {preferred_name} from {family_name|x} <a href="https://example.org/a?b=1&amp;c=2">link</a></div>';
$m=array('from'=>'test@example.org','subject'=>'Hello {first_name}','html'=>$html,'separate'=>'1','to'=>json_encode(array($J(0),$J(1),$J(3),$J(6))),'opts'=>'{"track_open":0,"track_click":0}');
$pv=cbm_r_preview($rq($m)); ok(!is_wp_error($pv)&&count($pv['list'])===4,'preview',is_wp_error($pv)?$pv->get_error_message():''); $views=array($pv['view']); foreach(array(1,2,3) as $i){$q=new WP_REST_Request('GET');$q->set_param('id',$pv['id']);$q->set_param('i',$i);$views[]=cbm_r_preview_one($q);}
array_map('unlink',glob("$R/sink/*.eml")); $n0=$wpdb->get_var("SELECT COUNT(*) FROM {$bt['m']}"); 
$rs=cbm_r_send($rq($m)); echo 'send: ',is_wp_error($rs)?$rs->get_error_message():json_encode(array($rs['sent'],$rs['state'])),"\n";
$got=array(); foreach(glob("$R/sink/*.eml") as $f){$t=file_get_contents($f); foreach($views as $v) if(false!==stripos($t,'<'.$v['email'].'>')||false!==stripos($t,$v['email'])) $got[$v['email']]=$t;}
$dec=function($t){ if(preg_match('/Content-Type: text\/html.*?\r?\n\r?\n(.*?)\r?\n--/s',$t,$h)) return preg_match('/^Content-Transfer-Encoding: base64/mi',$h[0])?base64_decode($h[1]):(preg_match('/^Content-Transfer-Encoding: quoted/mi',$h[0])?quoted_printable_decode($h[1]):$h[1]); return ''; };
$nz=function($s){return preg_replace('/\s+/','',$s);};
foreach($views as $v){$e=$dec($got[$v['email']]??''); ok($e&&$nz($e)===$nz($v['html']),'preview = sent: '.$v['email'].' | '.$v['subject'].' | '.$v['greeting'],substr($nz($e),0,900).' <> '.substr($nz($v['html']),0,900));}
$q=new WP_REST_Request('GET');$q->set_param('id','nope');$q->set_param('i',0); ok(is_wp_error(cbm_r_preview_one($q)),'old preview refused');
$pv=cbm_r_preview($rq(array('separate'=>'','opts'=>'{}')+$m)); ok(count($pv['view']['line']['to'])===4,'shared lists everyone'); 
$pv=cbm_r_preview($rq(array('opts'=>'{"mailtype":"list"}')+$m)); ok(strpos($pv['view']['html'],'nsubscribe')&&$pv['view']['unsub'],'list email shows unsubscribe line: '.$pv['view']['unsub']);
$rs=cbm_r_send($rq(array('html'=>'<div>Hi {frist_name},</div>')+$m)); ok(is_wp_error($rs),'typo blocked: '.(is_wp_error($rs)?$rs->get_error_message():''));
array_map('unlink',glob("$R/sink/*.eml")); $ts=cbm_r_test($rq($m)); echo 'test: ',is_wp_error($ts)?$ts->get_error_message():json_encode($ts),"\n"; $t=file_get_contents(glob("$R/sink/*.eml")[0]??'/dev/null'); preg_match('/^Subject:.*$/m',$t,$h); echo $h[0]??'none','  ',substr(strip_tags($dec($t)),0,100),"\n";
$rows=(array)$wpdb->get_col("SELECT COUNT(*) FROM {$bt['m']} WHERE token='cbmtestcbmtestcbmtes'"); ok('0'===(string)$rows[0],'nothing recorded for the test token');
// person route
$pr=cbm_r_person($rq(array('email'=>$E[4],'greeting'=>'Shalom friend','first'=>'','last'=>''))); ok(!is_wp_error($pr)&&cbm_persona_vals(cbm_persona($E[4]))['greeting']==='Shalom friend','person: greeting only',is_wp_error($pr)?$pr->get_error_message():$pr);
$wpdb->query('DELETE FROM '.cbm_book_t()." WHERE email='zz@example.org'"); $wpdb->query("DELETE FROM {$bt['b']}"); $wpdb->query("DELETE FROM {$bt['m']}"); $wpdb->query('DELETE FROM '.cbm_sig_t('outcome')); 
cbm_persona_save($E[2],array('spouse'=>'')); cbm_persona_save($E[4],array('greeting'=>''));
echo $wpdb->last_error;
