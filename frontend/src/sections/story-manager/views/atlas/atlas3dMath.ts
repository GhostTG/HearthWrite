export type Vec3 = [number, number, number];

export type AtlasViewMode = "2d" | "3d";

export type Camera3D = {
  target: Vec3;
  yaw: number;      // radians around Y
  pitch: number;    // radians above horizon (0..PI/2)
  distance: number; // orbit distance
  fov: number;      // vertical FOV in radians
};

export function createDefaultCamera(preset: string): Camera3D {
  if (preset === "city") {
    return { target: [0, 0.02, 0], yaw: -0.78, pitch: 0.62, distance: 1.82, fov: (40 * Math.PI) / 180 };
  }
  if (preset === "floorplan") {
    return { target: [0, 0.02, 0], yaw: -0.58, pitch: 0.78, distance: 1.65, fov: (40 * Math.PI) / 180 };
  }
  if (preset === "orbital") {
    return { target: [0, 0.04, 0], yaw: -0.26, pitch: 0.44, distance: 1.88, fov: (40 * Math.PI) / 180 };
  }
  if (preset === "planet") {
    return { target: [0, 0, 0], yaw: -0.20, pitch: 0.24, distance: 1.78, fov: (36 * Math.PI) / 180 };
  }
  return { target: [0, 0.04, 0], yaw: -0.54, pitch: 0.74, distance: 1.98, fov: (42 * Math.PI) / 180 };
}

export function cameraPosition(cam: Camera3D): Vec3 {
  const cosP = Math.cos(cam.pitch);
  const sinP = Math.sin(cam.pitch);
  const sinY = Math.sin(cam.yaw);
  const cosY = Math.cos(cam.yaw);
  return [
    cam.target[0] + cam.distance * cosP * sinY,
    cam.target[1] + cam.distance * sinP,
    cam.target[2] + cam.distance * cosP * cosY,
  ];
}

/** Map normalized Atlas [0..100, 0..100] coordinates to 3D world space [-1..1, y, -0.625..0.625]. */
export function atlasPercentToWorld(px: number, py: number, elevY = 0): Vec3 {
  const u = Math.max(0, Math.min(1, px / 100));
  const v = Math.max(0, Math.min(1, py / 100));
  return [(u - 0.5) * 2.0, elevY, (v - 0.5) * 1.25];
}

export function lerp(a: number, b: number, t: number): number {
  return a + (b - a) * t;
}

export function smoothstep(t: number): number {
  const c = Math.max(0, Math.min(1, t));
  return c * c * (3 - 2 * c);
}

export function interpolateFlythrough(
  waypoints: Array<{ pos: Vec3; label: string }>,
  progress: number, // [0..1]
): Camera3D | null {
  if (waypoints.length === 0) return null;
  if (waypoints.length === 1) {
    const p = waypoints[0].pos;
    return {
      target: p,
      yaw: -0.5 + progress * Math.PI * 0.5,
      pitch: 0.58,
      distance: 0.95,
      fov: (42 * Math.PI) / 180,
    };
  }
  const segCount = waypoints.length - 1;
  const scaled = Math.max(0, Math.min(0.9999, progress)) * segCount;
  const idx = Math.floor(scaled);
  const localT = smoothstep(scaled - idx);
  const a = waypoints[idx].pos;
  const b = waypoints[Math.min(segCount, idx + 1)].pos;

  const target: Vec3 = [
    lerp(a[0], b[0], localT),
    lerp(a[1], b[1], localT) + 0.03,
    lerp(a[2], b[2], localT),
  ];
  const heading = Math.atan2(b[0] - a[0], b[2] - a[2]);
  const yaw = heading + Math.PI + Math.sin(progress * Math.PI * 2) * 0.22;
  return {
    target,
    yaw,
    pitch: 0.52,
    distance: 0.92,
    fov: (42 * Math.PI) / 180,
  };
}
