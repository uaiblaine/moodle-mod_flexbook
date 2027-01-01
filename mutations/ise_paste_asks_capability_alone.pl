# ISE_paste_asks_capability_alone: the web service asks the edit capability of a source, not the rule.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                [, $sourcecontext] = util::require_import_source_access($instanceid);~;
    $to = q~                [, $sourcecontext] = util::resolve_instance_context($instanceid);
                require_capability('mod/flexbook:edit', $sourcecontext);~;
}
s/\Q$from\E/$to/;
