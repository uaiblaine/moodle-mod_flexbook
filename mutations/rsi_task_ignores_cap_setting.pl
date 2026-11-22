# RSI_task_ignores_cap_setting: The scheduled task ignores the reconcilemaxwindows setting.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~completion_reconciler::max_windows_setting()~;
    $to = q~completion_reconciler::MAX_WINDOWS_PER_RUN~;
}
s/\Q$from\E/$to/;
