import { isIP } from "node:net";
import { networkInterfaces } from "node:os";
import mdns from "multicast-dns";
import { Bonjour } from "bonjour-service";
export function privateIPv4(ip) {
  return (
    isIP(ip) === 4 &&
    (/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/.test(ip) ||
      /^127\.0\.0\.[12]$/.test(ip))
  );
}
export function interfaces(inventory = networkInterfaces()) {
  return Object.entries(inventory).flatMap(([name, items]) =>
    (items ?? [])
      .filter((a) => a.family === "IPv4" && privateIPv4(a.address))
      .map((a) => ({ name, address: a.address, internal: a.internal })),
  );
}
export function selectAddresses(policy, inventory) {
  if (
    !policy ||
    !Array.isArray(policy.interfaces) ||
    !policy.interfaces.length ||
    policy.interfaces.length > 4
  )
    throw Error("Explicit interface selection required");
  const all = interfaces(inventory),
    selected = all.filter((a) => policy.interfaces.includes(a.name));
  if (policy.interfaces.some((n) => !selected.some((a) => a.name === n)))
    throw Error("Selected interface unavailable; no automatic fallback");
  return [...new Set(selected.map((a) => a.address))].sort();
}
export function advertisement(profile) {
  return {
    name: "Nexora-" + profile.installation.slice(0, 8),
    type: "nexora",
    protocol: "tcp",
    host: `nexora-${profile.installation}.local`,
    port: profile.http,
    txt: { installation: profile.installation, protocol: "1", tls: "required" },
  };
}
export function records(profile, address, ttl = 120) {
  const data = advertisement(profile),
    name = data.name + "._nexora._tcp.local";
  return [
    { name: "_nexora._tcp.local", type: "PTR", ttl, data: name },
    {
      name,
      type: "SRV",
      ttl,
      data: {
        port: profile.network?.port ?? profile.http,
        target: data.host,
        priority: 0,
        weight: 0,
      },
    },
    {
      name,
      type: "TXT",
      ttl,
      data: Object.entries(data.txt).map(([k, v]) => Buffer.from(k + "=" + v)),
    },
    { name: data.host, type: "A", ttl, data: address },
  ];
}
export function announce(
  profile,
  addresses,
  onError = () => {},
  Factory = mdns,
) {
  const sockets = addresses
    .filter((a) => !a.startsWith("127."))
    .map((address) => {
      const socket = Factory({ interface: address });
      socket.on("error", onError);
      socket.on("query", (q) => {
        if (
          q.questions?.some((v) =>
            ["_nexora._tcp.local", advertisement(profile).host].includes(
              v.name,
            ),
          )
        )
          socket.respond({ answers: records(profile, address) });
      });
      socket.respond({ answers: records(profile, address) });
      return { socket, address };
    });
  return () => {
    for (const { socket, address } of sockets) {
      socket.respond({ answers: records(profile, address, 0) }, () =>
        socket.destroy(),
      );
    }
  };
}
if (process.argv.includes("--interfaces"))
  console.log(JSON.stringify(interfaces()));
if (process.argv.includes("--discover")) {
  const index = process.argv.indexOf("--interface"),
    address = process.argv[index + 1];
  if (index < 0 || !interfaces().some((a) => a.address === address))
    throw Error("Choose one listed private interface");
  const bus = new Bonjour({ interface: address }),
    found = new Map();
  const browser = bus.find({ type: "nexora" }, (s) => {
    const id = s.txt?.installation;
    if (/^[a-f0-9-]{36}$/.test(id ?? ""))
      found.set(id, {
        installation: id,
        host: s.host,
        port: s.port,
        addresses: s.addresses,
        trusted: false,
      });
  });
  setTimeout(() => {
    browser.stop();
    bus.destroy();
    console.log(JSON.stringify([...found.values()]));
  }, 5000);
}
