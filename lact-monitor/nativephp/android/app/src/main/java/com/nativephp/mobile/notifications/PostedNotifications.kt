package com.nativephp.mobile.notifications

import android.content.Context

/**
 * Tracks the Android notification ids the app has posted, in SharedPreferences.
 * `Notifications.CancelAll` needs the list to dismiss everything on master-off
 * without enumerating the system's whole notification tray.
 */
object PostedNotifications {
    private const val PREFS = "posted_notifications"
    private const val KEY_IDS = "ids"

    fun remember(context: Context, id: Int) {
        val ids = all(context).toMutableSet()
        ids += id
        write(context, ids)
    }

    fun forget(context: Context, id: Int) {
        val ids = all(context).toMutableSet()
        ids -= id
        write(context, ids)
    }

    fun all(context: Context): Set<Int> {
        return context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getStringSet(KEY_IDS, emptySet())
            ?.mapNotNull { it.toIntOrNull() }
            ?.toSet()
            ?: emptySet()
    }

    fun clear(context: Context) {
        write(context, emptySet())
    }

    private fun write(context: Context, ids: Set<Int>) {
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit()
            .putStringSet(KEY_IDS, ids.map { it.toString() }.toSet())
            .apply()
    }
}