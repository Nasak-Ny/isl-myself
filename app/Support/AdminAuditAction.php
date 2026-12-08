<?php

namespace App\Support;

enum AdminAuditAction: string
{
    case CapabilityGranted = 'capability_granted';
    case CapabilityRevoked = 'capability_revoked';
    case AccountSuspended = 'account_suspended';
    case AccountReactivated = 'account_reactivated';
    case SharedExerciseCreated = 'shared_exercise_created';
    case SharedExerciseUpdated = 'shared_exercise_updated';
    case SharedExerciseArchived = 'shared_exercise_archived';
    case SharedExerciseRestored = 'shared_exercise_restored';
    case SharedFoodCreated = 'shared_food_created';
    case SharedFoodUpdated = 'shared_food_updated';
    case SharedFoodArchived = 'shared_food_archived';
    case SharedFoodRestored = 'shared_food_restored';
    case SharedFoodServingCreated = 'shared_food_serving_created';
    case SharedFoodServingUpdated = 'shared_food_serving_updated';
    case SharedFoodServingArchived = 'shared_food_serving_archived';
    case SharedFoodServingRestored = 'shared_food_serving_restored';
    case SharedFoodIllustrationChanged = 'shared_food_illustration_changed';
}
