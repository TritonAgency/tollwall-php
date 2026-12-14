<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/** 403 plan_limit, limit_reached, plan_test_only, plan_feature: the project's plan does not allow it. */
class PlanLimitException extends PermissionException
{
}
