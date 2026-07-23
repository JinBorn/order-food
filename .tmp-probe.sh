cd /www/43w-oa-v2
php vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff 2>&1 | tail -n 3
php vendor/bin/psalm --no-progress src/MealMenu/MenuRule.php src/MealMenu/MenuService.php src/MealOrder/OrderSelectionValidator.php 2>&1 | grep -E 'ERROR|No errors|errors found'
