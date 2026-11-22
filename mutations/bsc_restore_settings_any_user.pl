# BSC_restore_settings_any_user: Write the course settings row for any restoring user.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~if (empty($data) || $this->settingdone || !$this->user_may_write_settings()) {~;
    $to = q~if (empty($data) || $this->settingdone) {~;
}
s/\Q$from\E/$to/;
