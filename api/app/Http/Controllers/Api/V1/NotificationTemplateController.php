<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateNotificationTemplateRequest;
use App\Http\Resources\Api\V1\NotificationTemplateResource;
use App\Models\NotificationTemplate;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class NotificationTemplateController extends Controller
{
    /** List notification templates */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', NotificationTemplate::class);

        return NotificationTemplateResource::collection(NotificationTemplate::query()->orderBy('key')->paginate(50));
    }

    /** Show a template */
    public function show(NotificationTemplate $notificationTemplate): NotificationTemplateResource
    {
        Gate::authorize('viewAny', NotificationTemplate::class);

        return new NotificationTemplateResource($notificationTemplate);
    }

    /** Edit a template's wording and channels */
    public function update(UpdateNotificationTemplateRequest $request, NotificationTemplate $notificationTemplate): NotificationTemplateResource
    {
        $notificationTemplate->update($request->validated());

        return new NotificationTemplateResource($notificationTemplate);
    }
}
