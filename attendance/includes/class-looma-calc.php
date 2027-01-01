<?php
/**
 * Hours, leave and salary calculations. Mirrors lib/calc.js in the Node.js
 * version of the app; keep the two in step.
 */

if ( ! defined( 'LOOMA_ATT_CORE' ) ) {
	exit;
}

class Looma_Calc {

	/**
	 * Manual entries made on the clock-in page wait for the admin's approval
	 * (status 'pending'); until approved, and if rejected, they do not count.
	 */
	public static function counts( $s ) {
		return empty( $s['status'] ) || 'approved' === $s['status'];
	}

	public static function not_rejected( $s ) {
		return ( $s['status'] ?? '' ) !== 'rejected';
	}

	/**
	 * Minutes in one in/out session. An open session (no out time yet) counts
	 * up to $now_time when given (live view for today), otherwise 0.
	 */
	public static function session_minutes( $s, $now_time = null ) {
		$end = ! empty( $s['out'] ) ? $s['out'] : $now_time;
		if ( ! $end ) {
			return 0;
		}
		return max( 0, Looma_Time::to_minutes( $end ) - Looma_Time::to_minutes( $s['in'] ) );
	}

	/** A holiday is for everyone unless it lists employeeIds (then only for them). */
	public static function for_everyone( $h ) {
		return empty( $h['employeeIds'] );
	}

	/** Dates (YYYY-MM-DD => true) of holidays for everyone: these lower the month's working days. */
	public static function holiday_dates( $db ) {
		$out = array();
		foreach ( ( isset( $db['holidays'] ) && is_array( $db['holidays'] ) ) ? $db['holidays'] : array() as $h ) {
			if ( self::for_everyone( $h ) ) {
				$out[ $h['date'] ] = true;
			}
		}
		return $out;
	}

	/** Dates of holidays only for this person: a paid day off that lowers their required hours. */
	public static function personal_holiday_dates( $db, $employee_id ) {
		$out = array();
		foreach ( ( isset( $db['holidays'] ) && is_array( $db['holidays'] ) ) ? $db['holidays'] : array() as $h ) {
			if ( ! self::for_everyone( $h ) && in_array( $employee_id, $h['employeeIds'], true ) ) {
				$out[ $h['date'] ] = true;
			}
		}
		return $out;
	}

	/** Every day of the month except the weekly off days and holidays. */
	public static function default_working_days( $month, $weekly_offs, $holidays = array() ) {
		$n = 0;
		foreach ( Looma_Time::month_dates( $month ) as $d ) {
			if ( ! in_array( Looma_Time::weekday( $d ), $weekly_offs, false ) && ! isset( $holidays[ $d ] ) ) {
				$n++;
			}
		}
		return $n;
	}

	/** Same as the JavaScript version: Math.round((n + EPSILON) * 100) / 100 */
	public static function round2( $n ) {
		return floor( ( $n + PHP_FLOAT_EPSILON ) * 100 + 0.5 ) / 100;
	}

	private static function by_in( $a, $b ) {
		return strcmp( $a['in'], $b['in'] );
	}

	/**
	 * Per-employee, per-day attendance for a month. Only closed sessions count
	 * towards totals; open sessions from past days are flagged as missing a
	 * clock-out.
	 *
	 * A working day on which someone was present but worked `halfDayShortHours`
	 * (default 2) or more below the required hours counts as a half-day leave,
	 * and more than `fullDayShortHours` (default 5, i.e. under 4 h of 9) below as a full-day leave,
	 * unless a leave is already recorded for that day. The hours they did work
	 * still count, so they also add to extra hours for the incentive.
	 */
	public static function attendance_summary( $db, $month, $today = null ) {
		$dates      = Looma_Time::month_dates( $month );
		$last_date  = end( $dates );
		$prefix     = $month . '-';
		$settings   = $db['settings'];
		$work_start = isset( $settings['workStart'] ) ? $settings['workStart'] : null;
		$hpd        = (float) $settings['hoursPerDay'];
		$offs       = isset( $settings['weeklyOffs'] ) ? $settings['weeklyOffs'] : array();
		$holidays   = self::holiday_dates( $db );

		$short          = isset( $settings['halfDayShortHours'] ) ? (float) $settings['halfDayShortHours'] : 2;
		$half_day_below = $short > 0 ? ( $hpd - $short ) * 60 : null;
		$full_short     = isset( $settings['fullDayShortHours'] ) ? (float) $settings['fullDayShortHours'] : 5;
		$full_day_below = $full_short > 0 ? ( $hpd - $full_short ) * 60 : null;
		// absent working days count as unplanned leave from this date (empty = off)
		$sick_from = ! empty( $settings['sickLeaveFrom'] ) ? $settings['sickLeaveFrom'] : null;

		$in_month = function ( $d ) use ( $prefix ) {
			return 0 === strpos( $d, $prefix );
		};

		$employees = array();
		foreach ( $db['employees'] as $e ) {
			$sessions = array();
			foreach ( $db['sessions'] as $s ) {
				if ( $s['employeeId'] === $e['id'] && $in_month( $s['date'] ) && self::counts( $s ) ) {
					$sessions[] = $s;
				}
			}
			// skip people who were inactive, or had not joined yet, in this month
			if ( ! $sessions ) {
				$joined = isset( $e['joinedOn'] ) ? $e['joinedOn'] : '';
				if ( empty( $e['active'] ) || ( $joined && $joined > $last_date ) ) {
					continue;
				}
			}
			$leaves = array();
			foreach ( $db['leaves'] as $l ) {
				if ( $l['employeeId'] === $e['id'] && $in_month( $l['date'] ) ) {
					$leaves[] = $l;
				}
			}

			// days with any attendance (approved or still waiting) or a leave request waiting for approval
			$attended = array();
			foreach ( $db['sessions'] as $s ) {
				if ( $s['employeeId'] === $e['id'] && $in_month( $s['date'] ) && self::not_rejected( $s ) ) {
					$attended[ $s['date'] ] = true;
				}
			}
			$requested = array();
			foreach ( ( isset( $db['leaveRequests'] ) ? $db['leaveRequests'] : array() ) as $r ) {
				if ( $r['employeeId'] === $e['id'] && 'pending' === $r['status'] ) {
					foreach ( ( isset( $r['dates'] ) ? $r['dates'] : array() ) as $d ) {
						$requested[ $d ] = true;
					}
				}
			}
			$joined_on  = isset( $e['joinedOn'] ) ? $e['joinedOn'] : '';
			// part of the month they worked here (joined, or left = marked inactive, mid-month): their incentive
			// base (100 points) is cut to the same part. Leave does not change it.
			$from   = ( $joined_on && $joined_on > $dates[0] ) ? $joined_on : $dates[0];
			$to     = $last_date;
			if ( empty( $e['active'] ) && $sessions ) {
				$to = max( array_column( $sessions, 'date' ) );
			}
			$wd_all = 0;
			$wd_emp = 0;
			foreach ( $dates as $d ) {
				if ( in_array( Looma_Time::weekday( $d ), $offs, false ) || isset( $holidays[ $d ] ) ) {
					continue;
				}
				$wd_all++;
				if ( $d >= $from && $d <= $to ) {
					$wd_emp++;
				}
			}
			$employed_share = $wd_all > 0 ? min( 1, $wd_emp / $wd_all ) : 1;
			$sick_start = $sick_from && $joined_on && $joined_on > $sick_from ? $joined_on : $sick_from;
			$sick_days  = 0;
			// staff who don't need to clock in get no automatic leave (unplanned or short day)
			$tracked = ! isset( $e['attendance'] ) || false !== $e['attendance'];
			$own     = self::personal_holiday_dates( $db, $e['id'] );
			// personal holidays on working days without leave: a day less of required hours
			$holiday_days = 0;
			foreach ( $dates as $d ) {
				if ( ! isset( $own[ $d ] ) || in_array( Looma_Time::weekday( $d ), $offs, false ) || isset( $holidays[ $d ] ) ) {
					continue;
				}
				$on_leave = false;
				foreach ( $leaves as $l ) {
					if ( $l['date'] === $d ) {
						$on_leave = true;
					}
				}
				if ( ! $on_leave ) {
					$holiday_days++;
				}
			}

			$days          = array();
			$total_minutes = 0;
			$days_present  = 0;
			$open_sessions = 0;
			$auto_half     = 0;
			$auto_full     = 0;
			// required hours come only from the days the person came in: each working day with attendance needs
			// hoursPerDay, less any leave on that day (½-day leave = half). Leave days, holidays and weekly offs need none.
			$required_days = 0;
			$all_minutes   = 0; // every clocked minute, also on offs / holidays / leave days (not used for pay)

			foreach ( $dates as $date ) {
				$day_sessions = array();
				foreach ( $sessions as $s ) {
					if ( $s['date'] === $date ) {
						$day_sessions[] = $s;
					}
				}
				usort( $day_sessions, array( __CLASS__, 'by_in' ) );
				$leave = null;
				foreach ( $leaves as $l ) {
					if ( $l['date'] === $date ) {
						$leave = $l;
						break;
					}
				}
				if ( ! $day_sessions && ! $leave ) {
					// also for someone marked inactive (left): days they did not come are not paid
					$sick = $tracked && $sick_start && $today && $date >= $sick_start && $date < $today
						&& ! isset( $attended[ $date ] ) && ! isset( $requested[ $date ] )
						&& ! in_array( Looma_Time::weekday( $date ), $offs, false ) && ! isset( $holidays[ $date ] ) && ! isset( $own[ $date ] );
					if ( $sick ) {
						$days[ $date ] = array(
							'minutes'     => 0,
							'sessions'    => array(),
							'leave'       => null,
							'firstIn'     => null,
							'lastOut'     => null,
							'late'        => false,
							'open'        => 0,
							'running'     => 0,
							'autoFullDay' => false,
							'autoHalfDay' => false,
							'sick'        => true,
						);
						$sick_days++;
					}
					continue;
				}

				$minutes    = 0;
				$open_count = 0;
				$outs       = array();
				foreach ( $day_sessions as $s ) {
					$minutes += self::session_minutes( $s );
					if ( empty( $s['out'] ) ) {
						$open_count++;
					} else {
						$outs[] = $s['out'];
					}
				}
				sort( $outs );
				// an open session today just means the person is still in
				$running  = ( $date === $today ) ? $open_count : 0;
				$open     = $open_count - $running;
				$first_in = $day_sessions ? $day_sessions[0]['in'] : null;

				$eligible = $tracked && ! $leave && $day_sessions && ! $open && ! $running
					&& ( ! $today || $date < $today ) && ! in_array( Looma_Time::weekday( $date ), $offs, false ) && ! isset( $holidays[ $date ] ) && ! isset( $own[ $date ] );
				$full     = $eligible && null !== $full_day_below && $minutes < $full_day_below;
				$half     = $eligible && ! $full && null !== $half_day_below && $minutes <= $half_day_below;

				$days[ $date ] = array(
					'minutes'     => $minutes,
					'sessions'    => $day_sessions,
					'leave'       => $leave,
					'firstIn'     => $first_in,
					'lastOut'     => $outs ? end( $outs ) : null,
					'late'        => (bool) ( $first_in && $work_start && $first_in > $work_start ),
					'open'        => $open,
					'running'     => $running,
					'autoFullDay' => (bool) $full,
					'autoHalfDay' => (bool) $half,
					'sick'        => false,
				);
				$all_minutes   += $minutes;
				$open_sessions += $open;
				if ( $day_sessions ) {
					$days_present++;
				}
				if ( $full ) {
					$auto_full++;
				}
				// worked and required hours both count only working days the person came in: weekly offs, holidays,
				// own holidays and full-day leave days are left out of both (½-day leave: the hours count, 4½ h required)
				if ( $day_sessions && ! $running && ! in_array( Looma_Time::weekday( $date ), $offs, false ) && ! isset( $holidays[ $date ] ) && ! isset( $own[ $date ] ) ) {
					$off_part = $leave ? ( isset( $leave['portion'] ) ? (float) $leave['portion'] : 0 ) : ( $full ? 1 : ( $half ? 0.5 : 0 ) );
					if ( $off_part < 1 ) {
						$required_days += 1 - $off_part;
						$total_minutes += $minutes;
					}
				}
				if ( $half ) {
					$auto_half++;
				}
			}

			$recorded = 0;
			foreach ( $leaves as $l ) {
				$recorded += isset( $l['portion'] ) ? (float) $l['portion'] : 0;
			}

			$employees[] = array(
				'id'                => $e['id'],
				'name'              => $e['name'],
				'position'          => isset( $e['position'] ) ? $e['position'] : '',
				'active'            => ! empty( $e['active'] ),
				'basicSalary'       => isset( $e['basicSalary'] ) ? $e['basicSalary'] : 0,
				'incentive'         => ! isset( $e['incentive'] ) || false !== $e['incentive'],
				'attendance'        => $tracked,
				'totalMinutes'      => $total_minutes,
				'allMinutes'        => $all_minutes,
				'daysPresent'       => $days_present,
				'leaveDays'         => $recorded + $auto_half * 0.5 + $auto_full + $sick_days,
				'recordedLeaveDays' => $recorded,
				'autoHalfDays'      => $auto_half,
				'autoFullDays'      => $auto_full,
				'sickDays'          => $sick_days,
				'holidayDays'       => $holiday_days,
				'requiredDays'      => $required_days,
				'employedShare'     => $employed_share,
				'openSessions'      => $open_sessions,
				'days'              => $days,
			);
		}

		return array(
			'month'     => $month,
			'dates'     => $dates,
			'employees' => $employees,
		);
	}

	/**
	 * Salary + incentive for a month.
	 *
	 *  Monthly salary  = basic - (basic / workingDays) * leaveDays
	 *  Required hours  = days the person came in (less leave on those days) * hoursPerDay;
 *                    leave is not counted. Staff who don't clock in: (workingDays - leaveDays) * hoursPerDay
	 *  Extra hours     = max(0, workedHours - requiredHours)
	 *
	 *  Incentive pool  = totalSales * incentivePercent%            (default 1%)
 *  Points          = 100 (× part of the month employed, for joiners / leavers) + incentivePointsPerHour × (extra hours − short hours), never below 0 (default 3 a
 *                    point per hour); each person gets pool × own points ÷ everyone's points.
 *  (older rule below, kept for reference: score = worked × worked ÷ required)
	 *  Shared by target achievement: each person's score is
	 *      workedHours * (workedHours / requiredHours)
	 *  so working beyond the requirement raises the share faster than hours
	 *  alone, and falling short lowers it. Share = own score / everyone's score.
	 * Staff with the incentive switched off get none and are left out.
	 */
	public static function compute_salary( $rows, $working_days, $total_sales, $settings ) {
		$hpd        = (float) $settings['hoursPerDay'];
		$pool       = (float) $total_sales * (float) ( $settings['incentivePercent'] ?? 1 ) / 100;
		// points for each hour more (or less) than required (default 3)
		$pph        = isset( $settings['incentivePointsPerHour'] ) ? (float) $settings['incentivePointsPerHour'] : 3;

		$base = array();
		foreach ( $rows as $r ) {
			$basic                 = (float) $r['basicSalary'];
			$leave_days            = min( $r['leaveDays'], $working_days );
			$holiday_days          = isset( $r['holidayDays'] ) ? (float) $r['holidayDays'] : 0; // personal holidays: paid, but no hours expected
			// staff who don't clock in count as working exactly their required hours
			$tracked               = ! isset( $r['attendance'] ) || false !== $r['attendance'];
			// clock-in staff: hours per day × the days they came in (leave not counted); others: the month less leave
			$required              = $tracked && isset( $r['requiredDays'] ) ? $r['requiredDays'] * $hpd : max( 0, $working_days - $leave_days - $holiday_days ) * $hpd;
			$worked                = $tracked ? $r['totalMinutes'] / 60 : $required;
			$r['attendance']       = $tracked;
			$per_day               = $working_days > 0 ? $basic / $working_days : 0;
			$r['basicSalary']      = $basic;
			$r['workedHours']      = $worked;
			$r['leaveDays']        = $leave_days;
			$r['requiredHours']    = $required;
			$r['extraHours']       = max( 0, $worked - $required );
			$r['shortHours']       = max( 0, $required - $worked );
			$r['perDay']           = $per_day;
			$r['leaveDeduction']   = min( $basic, $per_day * $leave_days );
			$r['incentive']        = ! isset( $r['incentive'] ) || false !== $r['incentive'];
			// share of the target reached (1 = exactly the required hours)
			$r['achievement']      = $required > 0 ? $worked / $required : ( $worked > 0 ? 1 : 0 );
			// points: 100 for the regular work + pph per extra hour − pph per short hour (never below 0); nobody
			// in the month (nothing required, nothing worked) gets none
			$r['score']            = ( $r['incentive'] && ( $required > 0 || $worked > 0 ) ) ? max( 0, 100 * ( isset( $r['employedShare'] ) ? (float) $r['employedShare'] : 1 ) + $pph * ( $worked - $required ) ) : 0;
			$base[]                = $r;
		}

		$total_score = 0;
		foreach ( $base as $r ) {
			$total_score += $r['score'];
		}

		$out = array();
		foreach ( $base as $r ) {
			$inc   = $total_score > 0 ? $pool * $r['score'] / $total_score : 0;
			$after = $r['basicSalary'] - $r['leaveDeduction'];
			$out[]     = array(
				'id'               => $r['id'],
				'name'             => $r['name'],
				'position'         => $r['position'],
				'basicSalary'      => self::round2( $r['basicSalary'] ),
				'daysPresent'      => $r['daysPresent'],
				'leaveDays'        => $r['leaveDays'],
				'workedHours'      => self::round2( $r['workedHours'] ),
				'requiredHours'    => self::round2( $r['requiredHours'] ),
				'extraHours'       => self::round2( $r['extraHours'] ),
				'shortHours'       => self::round2( $r['shortHours'] ),
				'incentive'        => $r['incentive'],
				'attendance'       => $r['attendance'],
				'achievement'      => self::round2( 100 * $r['achievement'] ),
				'score'            => self::round2( $r['score'] ),
				'incentiveShare'   => $total_score > 0 ? self::round2( 100 * $r['score'] / $total_score ) : 0,
				'perDay'           => self::round2( $r['perDay'] ),
				'leaveDeduction'   => self::round2( $r['leaveDeduction'] ),
				'salaryAfterLeave' => self::round2( $after ),
				'totalIncentive'   => self::round2( $inc ),
				'netPay'           => self::round2( $after + $inc ),
				'openSessions'     => $r['openSessions'],
				// leave breakdown for the payslip
				'recordedLeaveDays' => $r['recordedLeaveDays'] ?? 0,
				'autoHalfDays'      => $r['autoHalfDays'] ?? 0,
				'autoFullDays'      => $r['autoFullDays'] ?? 0,
				'sickDays'          => $r['sickDays'] ?? 0,
				'holidayDays'       => $r['holidayDays'] ?? 0,
				'requiredDays'      => $r['requiredDays'] ?? null,
				'employedShare'     => $r['employedShare'] ?? 1,
			);
		}

		$sum = function ( $k ) use ( $out ) {
			$t = 0;
			foreach ( $out as $r ) {
				$t += $r[ $k ];
			}
			return Looma_Calc::round2( $t );
		};

		$totals = array();
		foreach ( array( 'basicSalary', 'leaveDeduction', 'salaryAfterLeave', 'workedHours', 'extraHours', 'totalIncentive', 'netPay' ) as $k ) {
			$totals[ $k ] = $sum( $k );
		}

		return array(
			'workingDays'   => $working_days,
			'totalSales'    => (float) $total_sales,
			'pool'          => self::round2( $pool ),
			'undistributed' => self::round2( $total_score > 0 ? 0 : $pool ),
			'rows'          => $out,
			'totals'        => $totals,
		);
	}

	/**
	 * Salary and incentive for a month, optionally only up to a date (e.g. for
	 * someone leaving). Up to $until, attendance counts as usual; the working days
	 * left in the month after it count as leave for everyone, so salary is paid
	 * till that date and everyone's required hours (for the incentive) are only
	 * those up to that date. The incentive pool comes from $total_sales.
	 */
	public static function salary_for_month( $db, $month, $today, $working_days, $total_sales, $until = null ) {
		$dates    = Looma_Time::month_dates( $month );
		$offs     = isset( $db['settings']['weeklyOffs'] ) ? $db['settings']['weeklyOffs'] : array();
		$holidays = self::holiday_dates( $db );
		$src      = $db;
		$remain   = 0;
		$to_date  = null;
		$s_today  = $today;
		$cut      = ( $until && 0 === strpos( $until, $month . '-' ) && $until < end( $dates ) ) ? $until : null;
		if ( $cut ) {
			// nothing after the date counts: attendance, leave, requests, personal holidays
			$keep               = function ( $x ) use ( $cut ) {
				return $x['date'] <= $cut;
			};
			$src['sessions']    = array_values( array_filter( $db['sessions'], $keep ) );
			$src['leaves']      = array_values( array_filter( $db['leaves'], $keep ) );
			$src['leaveRequests'] = array();
			foreach ( ( isset( $db['leaveRequests'] ) ? $db['leaveRequests'] : array() ) as $r ) {
				$r['dates']             = array_values(
					array_filter(
						isset( $r['dates'] ) ? $r['dates'] : array(),
						function ( $d ) use ( $cut ) {
							return $d <= $cut;
						}
					)
				);
				$src['leaveRequests'][] = $r;
			}
			$src['holidays'] = array_values(
				array_filter(
					isset( $db['holidays'] ) ? $db['holidays'] : array(),
					function ( $h ) use ( $cut ) {
						return self::for_everyone( $h ) || $h['date'] <= $cut;
					}
				)
			);
			$to_date = 0;
			foreach ( $dates as $d ) {
				if ( $d <= $cut && ! in_array( Looma_Time::weekday( $d ), $offs, false ) && ! isset( $holidays[ $d ] ) ) {
					$to_date++;
				}
			}
			$remain  = max( 0, $working_days - $to_date );
			$next    = Looma_Time::add_days( $cut, 1 );
			$s_today = ( $today && $today < $next ) ? $today : $next;
		}
		$summary = self::attendance_summary( $src, $month, $s_today );
		$rows    = array();
		foreach ( $summary['employees'] as $e ) {
			$e['leaveDays'] = $e['leaveDays'] + $remain;
			$rows[]         = $e;
		}
		$result = self::compute_salary( $rows, $working_days, $total_sales, $db['settings'] );
		foreach ( $result['rows'] as $i => $r ) {
			$result['rows'][ $i ]['futureLeaveDays'] = $remain;
		}
		$result['until']             = $cut;
		$result['workingDaysToDate'] = $to_date;
		$result['remainingDays']     = $remain;
		return $result;
	}
}
