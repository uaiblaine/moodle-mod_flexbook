# BN_report_identity_without_capability: An identity field counts whether or not the viewer may see identity fields.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~|| in_array('email', \core_user\fields::get_identity_fields($context, false), true);~;
    $to0 = q~|| in_array('email', \core_user\fields::get_identity_fields(null, false), true);~;
}
s/\Q$from0\E/$to0/;
