# ST16_user_access_capability_only: Another user's data is reached on the capability alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($context, $capability);
        if ($context instanceof \context_module) {~;
    $to = q~        require_capability($capability, $context);
        if ($context instanceof \context_module) {~;
}
s/\Q$from\E/$to/;
