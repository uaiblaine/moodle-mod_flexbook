# BN_report_identity_without_capability: An identity field counts whether or not the viewer may see identity fields.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\mod_interactivevideo\local\report_rows::email_shown($context)~;
    $to = q~in_array('email', \core_user\fields::get_identity_fields(null, false), true)~;
}
s/\Q$from\E/$to/;
