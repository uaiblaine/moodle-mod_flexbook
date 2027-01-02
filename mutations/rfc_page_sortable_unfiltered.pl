# RFC_page_sortable_unfiltered: The page is handed the sortable columns of the setting, not its viewer's.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\mod_flexbook\local\report_descriptor::sortable_columns($context)~;
    $to = q~array_keys(\mod_interactivevideo\local\report_page::sort_expressions(
        \mod_interactivevideo\local\report_rows::report_fields($reportmodule)
    ))~;
}
s/\Q$from\E/$to/;
