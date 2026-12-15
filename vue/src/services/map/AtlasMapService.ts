import type { Atlas } from '@/models/interfaces/Atlas'
import type {
  AtlasMap,
  FilteredQGISLayerFeatures,
  QGISLayerFeatures
} from '@/models/interfaces/map/AtlasMap'
import type { AtlasLayer } from '@/models/interfaces/map/Layer'
import { QgisMapMaplibreService } from '../qgisMap/QgisMapMaplibreService'
import { apiClient } from '@/plugins/axios/api'
import { fetchImageAsBase64 } from '../utils/UtilsService'
import type { AtlasStoreType, MyMapStoreType } from '@/models/interfaces/Stores'
import type { AppLayerLegendItem, AtlasLayerLegendItem } from '@/models/interfaces/map/Legend'
import { LayerType } from '@/models/enums/geo/LayerType'
import type { LngLat } from 'maplibre-gl'
import { addNotification } from '../notifications/NotificationService'
import { NotificationType } from '@/models/enums/app/NotificationType'
import { i18n } from '@/plugins/i18n'

export class AtlasMapService {
  static qgisServerURL = import.meta.env.VITE_QGIS_SERVER_URL
  static mapStore: MyMapStoreType | null = null
  static atlasStore: AtlasStoreType | null = null

  static async initAtlasLayers(
    mapStore: MyMapStoreType,
    atlasStore: AtlasStoreType
  ): Promise<void> {
    this.mapStore = mapStore
    this.atlasStore = atlasStore
    await this.atlasStore.getAll()
    // Repart d'une liste vide : les entrées d'une précédente initialisation ne doivent pas
    // être réutilisées par le partage d'état entre atlas (voir setAtlasLayers)
    this.mapStore.atlasMaps.splice(0, this.mapStore.atlasMaps.length)
    for (const atlas of this.atlasStore.atlasList) {
      const atlasLayers = await this.setAtlasLayers(atlas)
      this.mapStore.atlasMaps.push(...atlasLayers)
    }
  }

  static async setAtlasLayers(atlas: Atlas): Promise<AtlasMap[]> {
    const atlasMaps: AtlasMap[] = []

    for (const map of atlas.maps) {
      // Une même carte QGIS peut appartenir à plusieurs atlas (Observatoire et Catalogue).
      // Elle n'a alors qu'UNE source sur la carte Maplibre (identifiée par l'IRI de la carte) :
      // les entrées partagent donc le même état d'affichage (mainLayer et subLayers),
      // pour que cocher la carte dans un atlas soit visible depuis l'autre.
      const sharedAtlasMap =
        this.mapStore?.atlasMaps.find((x) => x.id === map['@id']) ??
        atlasMaps.find((x) => x.id === map['@id'])
      if (sharedAtlasMap) {
        atlasMaps.push({
          id: map['@id'],
          mainLayer: sharedAtlasMap.mainLayer,
          subLayers: sharedAtlasMap.subLayers,
          qgisProjectName: map.qgisProject.name,
          atlasId: atlas['@id'],
          needsToBeVisualiseAsPlainImageInsteadOfWMS: map.needsToBeVisualiseAsPlainImageInsteadOfWMS
        })
        continue
      }

      let isMainLayerShown = false
      const activeSubLayers: string[] = []

      if (this.mapStore?.deserializedMapState) {
        isMainLayerShown = !!this.mapStore.deserializedMapState.layers.atlasMaps?.some(
          (atlasMap) => atlasMap.id === map['@id']
        )
        if (isMainLayerShown) {
          const atlasMap = this.mapStore.deserializedMapState.layers.atlasMaps?.find(
            (atlasMap) => atlasMap.id === map['@id']
          )
          if (atlasMap) {
            activeSubLayers.push(...atlasMap.subLayers)
          }
        }
      }

      const mainLayer: AtlasLayer = {
        id: map['@id'],
        name: map.name,
        isShown: isMainLayerShown,
        icon: map.logo?.contentUrl || '',
        opacity: 100,
        qgisMapType: map.qgisMapType,
        atlasGroup: atlas.atlasGroup
      }

      // Initialisation of sublayers with a placeholder for icons
      const subLayers: AtlasLayer[] =
        map.qgisProject.layers?.map((item) => ({
          id: item,
          name: item,
          isShown: activeSubLayers.includes(item),
          icon: '',
          opacity: 100,
          mapOrder: 0, //Used for change layer order in Qgis Server requests, updated from the legend component
          atlasGroup: atlas.atlasGroup
        })) ?? []

      atlasMaps.push({
        id: map['@id'],
        mainLayer: mainLayer,
        subLayers: subLayers,
        qgisProjectName: map.qgisProject.name,
        atlasId: atlas['@id'],
        needsToBeVisualiseAsPlainImageInsteadOfWMS: map.needsToBeVisualiseAsPlainImageInsteadOfWMS
      })

      // Loading sublayers icons in parallel
      ;(async () => {
        for (const subLayer of subLayers) {
          subLayer.icon =
            (await this.getSubLayerIcon(subLayer.id as string, map.qgisProject.name)) ||
            subLayer.icon
        }
      })()
    }
    return atlasMaps
  }

  static async getSubLayerIcon(layer: string, qgisProjectName: string): Promise<string> {
    const url = `${this.qgisServerURL}${qgisProjectName}?SERVICE=WMS&REQUEST=GetLegendGraphic&FORMAT=application/json&LAYER=${layer}`
    const response = await (await apiClient.get(url)).data
    let imageSrc = ''
    if (response.nodes && response.nodes.length > 0) {
      const result = response.nodes[0]
      if (result.icon) imageSrc = 'data:image/png;base64,' + result.icon
      else if (result.symbols && result.symbols.length > 0) {
        const url = `${this.qgisServerURL}${qgisProjectName}?SERVICE=WMS&REQUEST=GetLegendGraphic&FORMAT=image/png&LAYER=${layer}`
        imageSrc = (await fetchImageAsBase64(url)) as string
      }
    }

    return imageSrc
  }

  static handleAtlasLayersVisibility(
    atlasMaps: AtlasMap[],
    map: maplibregl.Map | null | undefined,
    qgismapId: string,
    alreadyAddedImageSources: string[]
  ) {
    if (!map) return
    // Les entrées d'une même carte QGIS (présente dans plusieurs atlas) partagent le même état
    // et la même source Maplibre : on ne traite donc qu'une seule entrée.
    const atlasMap = atlasMaps.find((x) => x.id === qgismapId)
    if (!atlasMap) return

    const source = atlasMap.id
    let keepSource = true
    const refreshSource = atlasMap.needsToBeVisualiseAsPlainImageInsteadOfWMS
    const sourceExists = map.getSource(source)
    const layersToAdd = []

    if (atlasMap.mainLayer.isShown || atlasMap.subLayers.some((layer) => layer.isShown)) {
      layersToAdd.push(
        ...atlasMap.subLayers.filter((layer) => layer.isShown).map((layer) => layer.name)
      )
    } else {
      if (atlasMap.needsToBeVisualiseAsPlainImageInsteadOfWMS) {
        keepSource = false
      }
    }

    if (!keepSource) {
      QgisMapMaplibreService.removeSourceAndLayers(map, source)
      return
    }
    if (refreshSource && keepSource && sourceExists) {
      QgisMapMaplibreService.updateMapImageSourceCoordinates(
        map,
        source,
        atlasMap.qgisProjectName,
        layersToAdd
      )
    } else {
      if (atlasMap.needsToBeVisualiseAsPlainImageInsteadOfWMS) {
        QgisMapMaplibreService.addImageSourceAndLayers(
          map,
          source,
          atlasMap.qgisProjectName,
          layersToAdd,
          !alreadyAddedImageSources.includes(source)
        )
      } else {
        QgisMapMaplibreService.addWMSSourceAndLayer(
          map,
          source,
          atlasMap.qgisProjectName,
          layersToAdd
        )
      }
    }
  }

  static async queryAtlasLayer(
    map: maplibregl.Map,
    coords: LngLat,
    legendList: (AppLayerLegendItem | AtlasLayerLegendItem)[],
    atlasMaps: AtlasMap[]
  ) {
    const mapToQuery = legendList.filter((legend) => legend.layerType === LayerType.ATLAS_LAYER)
    const results = await Promise.all(
      mapToQuery.map(async (atlas) => ({
        name: atlas.name,
        data: await QgisMapMaplibreService.getFeatureInfo(
          map,
          coords,
          atlasMaps.find((atl) => atl.mainLayer.name === atlas.name)?.qgisProjectName as string,
          atlas.subLayers.map((sub) => sub.name)
        )
      }))
    )
    const filteredResults = results
      .map((x) => {
        const data = Object.entries(x.data as QGISLayerFeatures).filter((arr) => arr[1].length > 0)
        if (data.length > 0) {
          return { name: x.name, data: data }
        } else return null
      })
      .filter(Boolean)

    if (filteredResults.length === 0) {
      addNotification(i18n.t('qgisQuery.noResult'), NotificationType.INFO)
      return
    }
    return filteredResults as FilteredQGISLayerFeatures[]
  }
}
