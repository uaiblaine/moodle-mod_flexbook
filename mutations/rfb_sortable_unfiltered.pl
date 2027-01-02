# RFB_sortable_unfiltered: The sortable columns are every report field.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~report_field_visibility::filter(report_rows::report_fields(self::get()), $context)~;
    $to = q~report_rows::report_fields(self::get())~;
}
s/\Q$from\E/$to/;
