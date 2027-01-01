# ISF_paste_asks_first_source_only: only the first source activity of a paste is asked.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                [, $sourcecontext] = util::require_import_source_access($instanceid);~;
    $to = q~                [, $sourcecontext] = empty($sourcecontexts)
                    ? util::require_import_source_access($instanceid)
                    : util::resolve_instance_context($instanceid);~;
}
s/\Q$from\E/$to/;
