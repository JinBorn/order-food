# 鐢ㄦ埛绠＄悊妯″潡 鈥?鎵ц璁″垝

## 瀹炴柦椤哄簭锛坈hecklist锛?
### 闃舵 A锛氬熀纭€璁炬柦
- [x] A1. `composer require yiisoft/db yiisoft/db-mysql yiisoft/db-migration`
- [x] A2. 鏂板 `config/common/di/db.php`锛圡ySQL 杩炴帴锛屽嚟鎹鐜鍙橀噺锛夛紱鍦?params 涓敞鍐?db-migration 閰嶇疆锛堣縼绉荤洰褰?`migrations/`銆佸懡鍚嶇┖闂达級
- [x] A3. 鎻愰啋鐢ㄦ埛鍦?`.env` 濉啓 `DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASSWORD`锛圓I 涓嶆敼 `.env`锛?- [x] A4. 鏂板杩佺Щ `AddIsAdminToOaUsers`锛坕s_admin smallint NOT NULL DEFAULT 0 AFTER status锛夊苟鎵ц `./yii migrate:up` 楠岃瘉

### 闃舵 B锛氬叡浜眰
- [x] B1. `src/Shared/Http/ApiResponse.php`锛氱粺涓€ JSON 鍝嶅簲 `{code, message, data}`
- [x] B2. `src/Shared/Exception/`锛欱usinessException / LogicException 绛夊紓甯稿眰绾?- [x] B3. API 寮傚父缁熶竴鎹曡幏锛氬紓甯?鈫?JSON + 鏃ュ織锛坋rror 绾у埆璁板綍鏈煡寮傚父锛?
### 闃舵 C锛氱敤鎴烽鍩?- [x] C1. `src/User/User.php` 瀹炰綋 + BRANCH/STATUS 甯搁噺锛?=鍚敤 0=绂佺敤锛?- [x] C2. `src/User/UserRepository.php`锛歠indById/findByUsername/鍒嗛〉绛涢€夋煡璇?insert/update
- [x] C3. `src/User/AuthService.php`锛歭ogin锛堢洂鍖?MD5+status==1 鏍￠獙锛?logout/currentUser/isAdmin
- [x] C4. `src/User/UserService.php`锛歝reate锛堝敮涓€鏍￠獙銆乻tatus=1锛?update/setStatus/resetPassword/setAdmin/changeOwnPassword锛堟棫瀵嗙爜鏍￠獙锛?
### 闃舵 D锛歐eb 鎺ュ彛
- [x] D1. `src/Web/Shared/Middleware/AuthMiddleware.php`锛?01锛? `AdminMiddleware.php`锛?03锛?- [x] D2. `src/Web/Auth/`锛歭ogin/logout/me 涓変釜 Action
- [x] D3. `src/Web/UserAdmin/`锛氬垪琛?鍒涘缓/缂栬緫/鐘舵€?閲嶇疆瀵嗙爜/璁剧鐞嗗憳 Action
- [x] D4. `src/Web/Profile/`锛氫釜浜轰俊鎭?鏀瑰瘑鐮?Action
- [x] D5. `config/common/routes.php` 娉ㄥ唽 API 鍒嗙粍锛堝惈涓棿浠讹級涓庨〉闈㈣矾鐢?
### 闃舵 E锛氬墠绔〉闈?- [x] E1. 涓嬭浇 Vue3 / Element Plus / icons 闈欐€佽祫婧愬埌 `public/static/vendor/`
- [x] E2. 绮剧畝椤甸潰 Layout锛堟敞鍏?CSRF meta銆佸紩鍏ラ潤鎬佽祫婧愶級
- [x] E3. 鐧诲綍椤?`/login`锛堝惈閿欒鎻愮ず銆佺櫥褰曞悗璺宠浆锛涙墜鏈鸿嚜閫傚簲锛?- [x] E4. 鐢ㄦ埛绠＄悊椤?`/users`锛堢瓫閫?鍒嗛〉琛ㄦ牸銆佸垱寤?缂栬緫瀵硅瘽妗嗐€佺鐢?閲嶇疆瀵嗙爜/璁剧鐞嗗憳鎿嶄綔锛涙墜鏈虹鍗＄墖鍖栵級
- [x] E5. 涓汉涓績椤?`/profile`锛堜俊鎭睍绀?鏀瑰瘑鐮佽〃鍗曪級

### 闃舵 F锛氶獙璇佷笌鏀跺熬
- [x] F1. `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff`
- [x] F2. `vendor/bin/psalm`锛堝鍙繍琛岋級涓?`composer test`锛坈odeception锛岀幇鏈夊浠朵笉鍥炲綊澶辫触锛?- [x] F3a. 鍦?VM 鐪熷疄 MySQL 浜嬪姟涓蛋閫氬垱寤衡啋鐧诲綍鈫掔紪杈戔啋鎺堟潈鈫掔瓫閫夆啋閲嶇疆瀵嗙爜鈫掔鐢紝骞跺洖婊氬叏閮ㄦ祴璇曟暟鎹?- [x] F3b. 浏览器手动验证登录→列表→CRUD→改密码→登出全流程，PC+手机分辨率各验证一遍（已由 UI 统一改造任务覆盖验证）

## 楠岃瘉鍛戒护

```bash
composer validate
./yii migrate:up            # 杩佺Щ
vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff
vendor/bin/psalm
composer test
./yii serve --port=8080     # 鎵嬪姩楠岃瘉
```

## 椋庨櫓涓庡洖婊氱偣

| 椋庨櫓 | 缂撹В/鍥炴粴 |
|---|---|
| 杩佺Щ璇激 oa_users 鏃ф暟鎹?| 杩佺Щ浠?ADD COLUMN锛涙墽琛屽墠寤鸿澶囦唤璇ヨ〃锛沝own 杩佺Щ DROP COLUMN 鍗冲洖婊?|
| DB 鍑嵁缂哄け瀵艰嚧鍚姩澶辫触 | A3 鎻愬墠鎻愰啋鐢ㄦ埛濉?.env锛沝b.php 缂哄彉閲忔椂缁欏嚭鏄庣‘鎶ラ敊 |
| CSRF 鎷︽埅 AJAX | 椤甸潰澹虫敞鍏?token锛屽墠绔粺涓€璇锋眰灏佽甯?header锛涜仈璋冩椂棣栦釜楠岃瘉鐐?|
| Element Plus 鎵嬫満绔綋楠屽樊 | E4 琛ㄦ牸鍦ㄧ獎灞忛檷绾т负鍗＄墖鍒楄〃锛汧3 寮哄埗鎵嬫満鍒嗚鲸鐜囬獙鏀?|
| 璇敼绂佸尯 | 涓嶅姩 `config/` 鐜版湁鏁忔劅閰嶇疆銆乣.env`銆佹棩蹇楄矾寰勶紱鍙柊澧炴枃浠?|

## 寮€濮嬪墠妫€鏌ワ紙task.py start 鍓嶏級

- [x] prd.md 楠屾敹鏍囧噯瀹屾暣
- [x] design.md 鎶€鏈璁″畬鏁?- [x] 鐢ㄦ埛宸插闃呬笁浠借鍒掓枃妗ｅ苟鍚屾剰寮€濮嬪疄鏂?