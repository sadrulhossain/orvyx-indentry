# Sample data only (dummy traders, suppliers, machines, chemicals). Each phase adds its seeders here.
# Needs the dev stack up: docker compose up -d --build --wait
.PHONY: demo demo-reset

# Adds the sample data (master data, then parties); safe to repeat (rows are matched by code and never overwritten).
demo:
	docker compose exec -T php php artisan db:seed --class=PartiesModuleSeeder --force
	docker compose exec -T php php artisan db:seed --class=DemoFlowSeeder --force

# Wipes the DATABASE and rebuilds it with all sample data. Development only: refuses when APP_ENV is not local.
demo-reset:
	docker compose exec -T php sh -c 'test "$$APP_ENV" = local || { echo "demo-reset: only with APP_ENV=local"; exit 1; }'
	docker compose exec -T php php artisan migrate:fresh --seed --force
	docker compose exec -T php php artisan db:seed --class=DemoFlowSeeder --force
