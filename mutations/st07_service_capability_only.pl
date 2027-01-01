# ST07_service_capability_only: The services' shared door asks a staff capability alone after validate_context().
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            coursestaff::require_staff($context, $capability);~;
    $to = q~            require_capability($capability, $context);~;
}
s/\Q$from\E/$to/;
