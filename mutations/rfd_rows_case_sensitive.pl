# RFD_rows_case_sensitive: A custom field whose short name has capitals is not found.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~profile_get_custom_field_data_by_shortname($shortname, false)~;
    $to = q~profile_get_custom_field_data_by_shortname($shortname)~;
}
s/\Q$from\E/$to/;
