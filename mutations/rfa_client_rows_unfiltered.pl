# RFA_client_rows_unfiltered: The client-side rows carry every report field.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\mod_interactivevideo\local\report_field_visibility::filter(
            \mod_interactivevideo\local\report_rows::report_fields(\mod_flexbook\local\report_descriptor::get()),
            $context
        );~;
    $to = q~\mod_interactivevideo\local\report_rows::report_fields(\mod_flexbook\local\report_descriptor::get());~;
}
s/\Q$from\E/$to/;
