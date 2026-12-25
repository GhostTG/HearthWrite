export type Vec3 = [number, number, number];
export type Mat4 = Float32Array;

export type AtlasViewMode = "2d" | "2.5d" | "3d" | "street";

export type Camera3D = {
  target: Vec3;
  yaw: number;      // radians around Y
  pitch: number;    // radians above horizon (0..PI/2)
  distance: number; // orbit distance (in 3D mode) or look-ahead (in street mode)
  fov: number;      // vertical FOV in radians
};

export function createDefaultCamera(mode: "2.5d" | "3d" | "street", preset: string): Camera3D {
  if (mode === "2.5d") {
    // Elevated illustrated tabletop diorama perspective (~55° pitch, clean telephoto FOV)
    if (preset === "world") {
      return { target: [0, 0.02, 0], yaw: -0.22, pitch: 0.94, distance: 1.92, fov: (34 * Math.PI) / 180 };
    }
    return { target: [0, 0.01, 0], yaw: -0.18, pitch: 0.98, distance: 1.78, fov: (34 * Math.PI) / 180 };
  }
  if (mode === "street") {
    if (preset === "city") {
      return { target: [0.02, 0.035, 0.08], yaw: -0.62, pitch: 0.16, distance: 0.34, fov: (56 * Math.PI) / 180 };
    }
    if (preset === "floorplan") {
      return { target: [0, 0.04, 0.05], yaw: -0.45, pitch: 0.22, distance: 0.42, fov: (56 * Math.PI) / 180 };
    }
    if (preset === "orbital" || preset === "planet") {
      return { target: [0.18, 0.04, 0.12], yaw: -0.68, pitch: 0.16, distance: 0.62, fov: (54 * Math.PI) / 180 };
    }
    return { target: [0, 0.08, 0.04], yaw: -0.52, pitch: 0.28, distance: 0.86, fov: (54 * Math.PI) / 180 };
  }
  if (preset === "city") {
    return { target: [0, 0.02, 0], yaw: -0.78, pitch: 0.62, distance: 1.82, fov: (40 * Math.PI) / 180 };
  }
  if (preset === "floorplan") {
    return { target: [0, 0.02, 0], yaw: -0.58, pitch: 0.78, distance: 1.65, fov: (40 * Math.PI) / 180 };
  }
  if (preset === "orbital") {
    return { target: [0, 0.04, 0], yaw: -0.48, pitch: 0.56, distance: 1.72, fov: (42 * Math.PI) / 180 };
  }
  if (preset === "planet") {
    return { target: [0, 0, 0], yaw: -0.45, pitch: 0.24, distance: 1.56, fov: (38 * Math.PI) / 180 };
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

export function perspective(fovRad: number, aspect: number, near: number, far: number): Mat4 {
  const f = 1 / Math.tan(fovRad / 2);
  const nf = 1 / (near - far);
  const out = new Float32Array(16);
  out[0] = f / Math.max(0.01, aspect);
  out[5] = f;
  out[10] = (far + near) * nf;
  out[11] = -1;
  out[14] = 2 * far * near * nf;
  return out;
}

export function lookAt(eye: Vec3, center: Vec3, up: Vec3 = [0, 1, 0]): Mat4 {
  let zx = eye[0] - center[0];
  let zy = eye[1] - center[1];
  let zz = eye[2] - center[2];
  let len = Math.hypot(zx, zy, zz) || 1;
  zx /= len; zy /= len; zz /= len;

  let xx = up[1] * zz - up[2] * zy;
  let xy = up[2] * zx - up[0] * zz;
  let xz = up[0] * zy - up[1] * zx;
  len = Math.hypot(xx, xy, xz) || 1;
  xx /= len; xy /= len; xz /= len;

  const yx = zy * xz - zz * xy;
  const yy = zz * xx - zx * xz;
  const yz = zx * xy - zy * xx;

  const out = new Float32Array(16);
  out[0] = xx; out[1] = yx; out[2] = zx; out[3] = 0;
  out[4] = xy; out[5] = yy; out[6] = zy; out[7] = 0;
  out[8] = xz; out[9] = yz; out[10] = zz; out[11] = 0;
  out[12] = -(xx * eye[0] + xy * eye[1] + xz * eye[2]);
  out[13] = -(yx * eye[0] + yy * eye[1] + yz * eye[2]);
  out[14] = -(zx * eye[0] + zy * eye[1] + zz * eye[2]);
  out[15] = 1;
  return out;
}

export function multiplyMat4(a: Mat4, b: Mat4): Mat4 {
  const out = new Float32Array(16);
  for (let col = 0; col < 4; col++) {
    const b0 = b[col * 4];
    const b1 = b[col * 4 + 1];
    const b2 = b[col * 4 + 2];
    const b3 = b[col * 4 + 3];
    out[col * 4]     = a[0] * b0 + a[4] * b1 + a[8]  * b2 + a[12] * b3;
    out[col * 4 + 1] = a[1] * b0 + a[5] * b1 + a[9]  * b2 + a[13] * b3;
    out[col * 4 + 2] = a[2] * b0 + a[6] * b1 + a[10] * b2 + a[14] * b3;
    out[col * 4 + 3] = a[3] * b0 + a[7] * b1 + a[11] * b2 + a[15] * b3;
  }
  return out;
}

export function projectPoint(worldPos: Vec3, vp: Mat4, width: number, height: number): { x: number; y: number; depth: number; visible: boolean } {
  const [x, y, z] = worldPos;
  const cx = vp[0] * x + vp[4] * y + vp[8]  * z + vp[12];
  const cy = vp[1] * x + vp[5] * y + vp[9]  * z + vp[13];
  const cz = vp[2] * x + vp[6] * y + vp[10] * z + vp[14];
  const cw = vp[3] * x + vp[7] * y + vp[11] * z + vp[15];
  if (cw <= 0.001) return { x: 0, y: 0, depth: 1, visible: false };
  const ndcX = cx / cw;
  const ndcY = cy / cw;
  const ndcZ = cz / cw;
  const visible = ndcZ >= -1 && ndcZ <= 1 && ndcX >= -1.25 && ndcX <= 1.25 && ndcY >= -1.25 && ndcY <= 1.25;
  return {
    x: (ndcX * 0.5 + 0.5) * width,
    y: (0.5 - ndcY * 0.5) * height,
    depth: ndcZ,
    visible,
  };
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
  streetMode: boolean,
): Camera3D | null {
  if (waypoints.length === 0) return null;
  if (waypoints.length === 1) {
    const p = waypoints[0].pos;
    return {
      target: p,
      yaw: -0.5 + progress * Math.PI * 0.5,
      pitch: streetMode ? 0.17 : 0.58,
      distance: streetMode ? 0.34 : 0.95,
      fov: ((streetMode ? 56 : 42) * Math.PI) / 180,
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
    lerp(a[1], b[1], localT) + (streetMode ? 0.02 : 0.03),
    lerp(a[2], b[2], localT),
  ];
  const heading = Math.atan2(b[0] - a[0], b[2] - a[2]);
  const yaw = heading + Math.PI + Math.sin(progress * Math.PI * 2) * 0.22;
  return {
    target,
    yaw,
    pitch: streetMode ? 0.16 : 0.52,
    distance: streetMode ? 0.32 : 0.92,
    fov: ((streetMode ? 56 : 42) * Math.PI) / 180,
  };
}
