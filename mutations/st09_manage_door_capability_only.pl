# ST09_manage_door_capability_only: The course-management door asks :manage alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        self::require_in_context($context, 'mod/flexbook:manage');
    }~;
    $to = q~        self::validate_context($context);
        if (!has_capability('mod/flexbook:manage', $context)) {
            throw new \moodle_exception('nopermission', 'mod_interactivevideo', '', $context->id);
        }
    }~;
}
s/\Q$from\E/$to/;
