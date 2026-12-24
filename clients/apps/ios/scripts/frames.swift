// A journey's film as pictures, for a look at the motion without a video
// player: swift frames.swift film.mov folder [seconds between two pictures]
import AppKit
import AVFoundation

let given = CommandLine.arguments
let film = AVURLAsset(url: URL(fileURLWithPath: given[1]))
let folder = URL(fileURLWithPath: given[2])
let every = given.count > 3 ? Double(given[3]) ?? 0.1 : 0.1

let maker = AVAssetImageGenerator(asset: film)
maker.requestedTimeToleranceBefore = .zero
maker.requestedTimeToleranceAfter = .zero
maker.maximumSize = CGSize(width: 440, height: 960)

try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
let length = try await film.load(.duration).seconds
for number in 0 ..< Int(length / every) {
    let moment = CMTime(seconds: Double(number) * every, preferredTimescale: 600)
    guard let picture = try? await maker.image(at: moment).image else { continue }
    let jpeg = NSBitmapImageRep(cgImage: picture).representation(using: .jpeg, properties: [.compressionFactor: 0.7])
    try jpeg?.write(to: folder.appendingPathComponent(String(format: "%04d.jpg", number)))
}
