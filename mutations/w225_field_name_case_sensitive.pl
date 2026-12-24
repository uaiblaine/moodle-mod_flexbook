# W225_field_name_case_sensitive: the report finds a custom field only by its exact short name.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~profile_get_custom_field_data_by_shortname($shortname, false)~;
    $to = q~profile_get_custom_field_data_by_shortname($shortname)~;
}
s/\Q$from\E/$to/;
