export function chatPresenceLabel(user,now=Date.now()){
    if(user?.online||user?.is_current_user)return 'Online now';
    if(!user?.last_seen_at)return 'Offline';
    const seen=Date.parse(user.last_seen_at);
    if(!Number.isFinite(seen))return 'Offline';
    const minutes=Math.max(1,Math.floor((now-seen)/60000));
    return `Offline · last seen ${minutes.toLocaleString('en-US')} ${minutes===1?'minute':'minutes'} ago`;
}
