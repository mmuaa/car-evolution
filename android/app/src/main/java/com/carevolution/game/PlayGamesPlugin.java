package com.carevolution.game;

import android.app.Activity;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.google.android.gms.games.GamesSignInClient;
import com.google.android.gms.games.PlayGames;
import com.google.android.gms.games.SnapshotsClient;
import com.google.android.gms.games.snapshot.Snapshot;
import com.google.android.gms.games.snapshot.SnapshotMetadataChange;
import java.nio.charset.StandardCharsets;

@CapacitorPlugin(name = "PlayGames")
public class PlayGamesPlugin extends Plugin {
    private static final String SNAPSHOT_NAME = "car_evolution_save";

    @PluginMethod
    public void signIn(PluginCall call) {
        Activity act = getActivity();
        if (act == null) { call.reject("No activity"); return; }
        GamesSignInClient signInClient = PlayGames.getGamesSignInClient(act);
        signInClient.isAuthenticated().addOnCompleteListener(authTask -> {
            boolean isAuth = authTask.isSuccessful() && authTask.getResult() != null && authTask.getResult().isAuthenticated();
            if (isAuth) {
                fetchPlayer(act, call);
            } else {
                signInClient.signIn().addOnCompleteListener(signTask -> {
                    boolean ok = signTask.isSuccessful() && signTask.getResult() != null && signTask.getResult().isAuthenticated();
                    if (ok) {
                        fetchPlayer(act, call);
                    } else {
                        JSObject ret = new JSObject();
                        ret.put("signedIn", false);
                        call.resolve(ret);
                    }
                });
            }
        });
    }

    private void fetchPlayer(Activity act, PluginCall call) {
        PlayGames.getPlayersClient(act).getCurrentPlayer().addOnCompleteListener(pTask -> {
            JSObject ret = new JSObject();
            ret.put("signedIn", true);
            if (pTask.isSuccessful() && pTask.getResult() != null) {
                ret.put("playerId", pTask.getResult().getPlayerId());
                ret.put("displayName", pTask.getResult().getDisplayName());
            }
            call.resolve(ret);
        });
    }

    @PluginMethod
    public void loadCloudSave(PluginCall call) {
        Activity act = getActivity();
        if (act == null) { call.reject("No activity"); return; }
        SnapshotsClient client = PlayGames.getSnapshotsClient(act);
        client.open(SNAPSHOT_NAME, true, SnapshotsClient.RESOLUTION_POLICY_MOST_RECENTLY_MODIFIED)
            .addOnCompleteListener(task -> {
                if (!task.isSuccessful() || task.getResult() == null || task.getResult().getData() == null) {
                    JSObject ret = new JSObject();
                    ret.put("ok", false);
                    call.resolve(ret);
                    return;
                }
                Snapshot snap = task.getResult().getData();
                try {
                    byte[] bytes = snap.getSnapshotContents().readFully();
                    String json = new String(bytes, StandardCharsets.UTF_8);
                    client.discardAndClose(snap);
                    JSObject ret = new JSObject();
                    ret.put("ok", true);
                    ret.put("data", json);
                    call.resolve(ret);
                } catch (Exception e) {
                    client.discardAndClose(snap);
                    JSObject ret = new JSObject();
                    ret.put("ok", false);
                    call.resolve(ret);
                }
            });
    }

    @PluginMethod
    public void saveCloudSave(PluginCall call) {
        Activity act = getActivity();
        String data = call.getString("data", "");
        if (act == null || data == null || data.isEmpty()) {
            JSObject ret = new JSObject(); ret.put("ok", false); call.resolve(ret); return;
        }
        SnapshotsClient client = PlayGames.getSnapshotsClient(act);
        client.open(SNAPSHOT_NAME, true, SnapshotsClient.RESOLUTION_POLICY_MOST_RECENTLY_MODIFIED)
            .addOnCompleteListener(task -> {
                if (!task.isSuccessful() || task.getResult() == null || task.getResult().getData() == null) {
                    JSObject ret = new JSObject(); ret.put("ok", false); call.resolve(ret); return;
                }
                Snapshot snap = task.getResult().getData();
                snap.getSnapshotContents().writeBytes(data.getBytes(StandardCharsets.UTF_8));
                SnapshotMetadataChange meta = new SnapshotMetadataChange.Builder()
                    .setDescription("Car Evolution Cloud Save")
                    .build();
                client.commitAndClose(snap, meta).addOnCompleteListener(cTask -> {
                    JSObject ret = new JSObject();
                    ret.put("ok", cTask.isSuccessful());
                    call.resolve(ret);
                });
            });
    }
}
