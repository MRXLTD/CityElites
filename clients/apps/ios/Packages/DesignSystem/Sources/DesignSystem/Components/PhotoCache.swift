import SwiftUI
import UIKit

/// Photos from the server, decoded once and kept in memory, so a card's
/// gallery is ready before it is swiped (user decision 2026-12-18: no grey
/// placeholder while swiping). A carousel asks for all of its photos as soon
/// as it appears; each photo is fetched once however many views want it.
@MainActor
public final class PhotoCache {
    public static let shared = PhotoCache()

    private let memory: NSCache<NSURL, UIImage> = {
        let cache = NSCache<NSURL, UIImage>()
        cache.totalCostLimit = 120 * 1024 * 1024
        return cache
    }()
    private var running: [URL: Task<UIImage?, Never>] = [:]

    private init() {}

    /// The photo when it is already in memory.
    public func cached(_ url: URL) -> UIImage? {
        memory.object(forKey: url as NSURL)
    }

    /// The photo, fetched and decoded if needed (nil when it cannot be loaded).
    public func load(_ url: URL) async -> UIImage? {
        if let image = cached(url) { return image }
        if let task = running[url] { return await task.value }
        let task = Task<UIImage?, Never> {
            guard let data = await Self.data(url) else { return nil }
            return await Task.detached(priority: .userInitiated) { UIImage(data: data)?.preparingForDisplay() }.value
        }
        running[url] = task
        let image = await task.value
        running[url] = nil
        if let image {
            memory.setObject(image, forKey: url as NSURL, cost: Int(image.size.width * image.size.height * image.scale * image.scale * 4))
        }
        return image
    }

    /// Without internet the copy on this phone, however old.
    private static func data(_ url: URL) async -> Data? {
        if let (data, _) = try? await URLSession.shared.data(from: url) { return data }
        return URLCache.shared.cachedResponse(for: URLRequest(url: url))?.data
    }

    /// Starts fetching photos that are not in memory yet.
    public func prefetch(_ urls: [URL]) {
        for url in urls where cached(url) == nil && running[url] == nil {
            Task { _ = await load(url) }
        }
    }
}
