# AI_report_page_raw_group: The report page takes the group from the address.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$group = \\mod_flexbook\\util::resolve_report_group($cm, $context, (int) groups_get_activity_group($cm, true));~;
    $to = q~$group = optional_param('group', 0, PARAM_INT);~;
}
s/\Q$from\E/$to/;
